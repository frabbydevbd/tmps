<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionEscalation;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingFeedback;
use App\Models\Organization\DepartmentSuperior;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Notifications\Meeting\MeetingActionNotification;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What happens after a meeting: deferring action items with a reason,
 * escalating overdue ones, and participants' feedback.
 */
final class MeetingFollowUpService
{
    public function __construct(private readonly MeetingService $meetings) {}

    /**
     * Push an open action item to a later date with a reason. Converted items
     * move their task's due date (under the task's own rules); the item keeps
     * the date agreed in the meeting.
     */
    public function defer(Meeting $meeting, MeetingActionItem $item, string $dueDate, string $reason): Meeting
    {
        $user = auth('api')->user();
        if (! $meeting->isManageableBy($user) && ! ($user->employee_id && $user->employee_id === $item->assignee_id)) {
            throw new ApiException('Only the action item owner or the people running the meeting can defer it.', 403);
        }
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
        $item->loadMissing('task.status');
        if (in_array($item->task?->status?->category, TaskStatus::CLOSED_CATEGORIES, true)) {
            throw new ApiException('This action item is already finished.', 422);
        }

        $from = $item->effectiveDueDate();
        if ($from && $dueDate <= $from) {
            throw ValidationException::withMessages(['due_date' => 'Choose a date after the current due date ('.CarbonImmutable::parse($from)->format('j M Y').').']);
        }

        DB::transaction(function () use ($meeting, $item, $dueDate, $reason, $from, $user) {
            if ($item->task) {
                app(TaskService::class)->updateTask(['due_date' => $dueDate, 'lock_version' => $item->task->lock_version], $item->task);
            } else {
                $item->due_date = $dueDate;
            }
            $item->deferral_count++;
            $item->save();
            $item->deferrals()->create(['from_date' => $from, 'to_date' => $dueDate, 'reason' => $reason, 'user_id' => $user->id]);
            $this->meetings->record($meeting, 'action_deferred', [
                'action_item' => ['to' => $item->title],
                'due_date' => ['from' => $from, 'to' => $dueDate],
            ], $reason);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Tell owners and then managers about overdue action items, one level at a
     * time. Each level is sent once per due date, so repeated runs are quiet
     * and a deferral starts the levels over. Limited to the given meetings
     * when any are passed.
     *
     * @param  array<int, int>  $meetingIds
     */
    public function escalateOverdue(?CarbonImmutable $today = null, array $meetingIds = []): int
    {
        $today ??= CarbonImmutable::today();
        $levels = collect(config('meetings.follow_up.escalation_levels'))->sortKeys();
        $sent = 0;

        MeetingActionItem::query()
            ->whereHas('meeting', fn ($query) => $query->where('status', '!=', Meeting::STATUS_CANCELLED))
            ->when($meetingIds, fn ($query) => $query->whereIn('meeting_id', $meetingIds))
            ->where(fn ($query) => $query
                ->where(fn ($own) => $own->whereNull('task_id')->whereNotNull('due_date')->where('due_date', '<', $today->toDateString()))
                ->orWhereHas('task', fn ($task) => $task->whereNotNull('due_date')->where('due_date', '<', $today->toDateString())
                    ->whereNull('archived_at')
                    ->whereHas('status', fn ($status) => $status->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES))))
            ->with(['meeting', 'task', 'assignee:id,name,department_id', 'escalations'])
            ->chunkById(200, function (Collection $items) use ($today, $levels, &$sent) {
                foreach ($items as $item) {
                    $sent += $this->escalate($item, $today, $levels);
                }
            });

        return $sent;
    }

    /**
     * Feedback totals for anyone who can see the meeting, the user's own
     * answer, and unsigned comments for the people running it.
     *
     * @return array<string, mixed>
     */
    public function feedback(Meeting $meeting): array
    {
        $user = auth('api')->user();
        $answers = $meeting->feedback()->orderByDesc('id')->get();
        $participants = $meeting->participants()->count();
        $mine = $user->employee_id ? $answers->firstWhere('employee_id', $user->employee_id) : null;

        return [
            'summary' => [
                'responses' => $answers->count(),
                'participants' => $participants,
                'response_percent' => $participants ? (int) round($answers->count() * 100 / $participants) : null,
                'average' => $answers->count() ? round($answers->avg('rating'), 1) : null,
                'clear_outcomes_percent' => $answers->whereNotNull('clear_outcomes')->count()
                    ? (int) round($answers->where('clear_outcomes', true)->count() * 100 / $answers->whereNotNull('clear_outcomes')->count())
                    : null,
                'ratings' => collect(range(1, 5))->mapWithKeys(fn (int $rating) => [$rating => $answers->where('rating', $rating)->count()])->all(),
            ],
            'mine' => $mine?->only(['rating', 'clear_outcomes', 'comment', 'updated_at']),
            'can_answer' => $this->canAnswer($meeting, $user),
            'open_until' => $this->feedbackClosesAt($meeting)->toIso8601String(),
            'comments' => $meeting->isManageableBy($user)
                ? $answers->whereNotNull('comment')->map(fn (MeetingFeedback $answer) => ['rating' => $answer->rating, 'comment' => $answer->comment, 'at' => $answer->updated_at])->values()->all()
                : null,
        ];
    }

    /**
     * @param  array{rating: int, clear_outcomes?: ?bool, comment?: ?string}  $data
     * @return array<string, mixed>
     */
    public function saveFeedback(Meeting $meeting, array $data): array
    {
        $user = auth('api')->user();
        if (! $this->canAnswer($meeting, $user)) {
            throw new ApiException($meeting->ends_at->isFuture()
                ? 'Feedback opens when the meeting is over.'
                : 'Only participants can give feedback, until '.$this->feedbackClosesAt($meeting)->format('j M').'.', 422);
        }

        MeetingFeedback::updateOrCreate(
            ['meeting_id' => $meeting->id, 'employee_id' => $user->employee_id],
            ['rating' => $data['rating'], 'clear_outcomes' => $data['clear_outcomes'] ?? null, 'comment' => ($data['comment'] ?? null) ?: null],
        );

        return $this->feedback($meeting);
    }

    private function canAnswer(Meeting $meeting, User $user): bool
    {
        return $user->employee_id
            && ! $meeting->isCancelled()
            && $meeting->ends_at->isPast()
            && now()->lte($this->feedbackClosesAt($meeting))
            && $meeting->participants()->where('employee_id', $user->employee_id)->exists();
    }

    private function feedbackClosesAt(Meeting $meeting): CarbonImmutable
    {
        return CarbonImmutable::parse($meeting->ends_at)->addDays((int) config('meetings.feedback_window_days'));
    }

    /**
     * Send the highest level reached that has not gone out for this due date;
     * lower levels it skipped are recorded as covered.
     */
    private function escalate(MeetingActionItem $item, CarbonImmutable $today, Collection $levels): int
    {
        $due = $item->effectiveDueDate();
        $daysOverdue = (int) CarbonImmutable::parse($due)->diffInDays($today);
        $done = $item->escalations->filter(fn (MeetingActionEscalation $row) => $row->due_date->toDateString() === $due)->pluck('level')->all();
        $reached = $levels->filter(fn (array $rule, int $level) => $daysOverdue >= $rule['after_days'] && ! in_array($level, $done, true));
        if ($reached->isEmpty()) {
            return 0;
        }

        $level = $reached->keys()->last();
        $recipients = $this->recipients($item, (bool) $reached->last()['notify_managers']);
        try {
            DB::transaction(function () use ($item, $reached, $due, $daysOverdue, $level, $recipients) {
                foreach ($reached->keys() as $covered) {
                    $item->escalations()->create([
                        'level' => $covered,
                        'due_date' => $due,
                        'days_overdue' => $daysOverdue,
                        'recipient_ids' => $covered === $level ? $recipients->pluck('id')->all() : [],
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Another run sent it first.
            return 0;
        }

        $ownerUserId = $item->assignee_id ? User::where('employee_id', $item->assignee_id)->value('id') : null;
        foreach ($recipients as $user) {
            $kind = $user->id === $ownerUserId ? MeetingActionNotification::OVERDUE : MeetingActionNotification::ESCALATED;
            if (in_array($kind, $user->notification_preferences['off'] ?? [], true)) {
                continue;
            }
            $user->notify(new MeetingActionNotification($item, $kind, $level, $daysOverdue, $due));
        }

        return $recipients->count();
    }

    /**
     * The owner, and for manager levels the organizer, chair and the owner's
     * department heads; only active users who can open the meeting.
     *
     * @return Collection<int, User>
     */
    private function recipients(MeetingActionItem $item, bool $withManagers): Collection
    {
        $meeting = $item->meeting;
        $employeeIds = array_filter([$item->assignee_id]);
        if ($withManagers) {
            $departmentId = $item->assignee_id ? Employee::withoutGlobalScopes()->whereKey($item->assignee_id)->value('department_id') : null;
            $employeeIds = [
                ...$employeeIds,
                $meeting->organizer_id,
                $meeting->chair_id,
                ...($departmentId ? DepartmentSuperior::where('department_id', $departmentId)->where('is_active', true)->pluck('employee_id')->all() : []),
            ];
        }

        return User::query()->whereIn('employee_id', array_unique(array_filter($employeeIds)))->where('is_active', true)->get()
            ->filter(fn (User $user) => Meeting::accessible($user)->whereKey($meeting->id)->exists())
            ->values();
    }
}
