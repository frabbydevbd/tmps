<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingParticipant;
use App\Models\Meeting\MeetingPreparationItem;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Getting ready for a meeting: a checklist with owners, a readiness score
 * from documented checks, and bringing unresolved action items forward from
 * the previous occurrence of a series.
 *
 * Readiness checks (each passes or not; the share passed is the percent):
 * - agenda_set: the agenda has at least one item.
 * - agenda_owned: every agenda item has an owner.
 * - agenda_fits: the agenda's minutes fit the scheduled time.
 * - objectives_set: objectives are written down.
 * - responses_in: every required participant has answered the invitation.
 * - one check per required checklist item: it is done.
 * Ready means every check passes; not started means none does.
 */
final class MeetingPreparationService
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function storeItem(Meeting $meeting, array $data): Meeting
    {
        $this->assertManageable($meeting);
        $this->assertOwner($data['owner_id'] ?? null, $meeting);

        DB::transaction(function () use ($meeting, $data) {
            $item = $meeting->preparationItems()->create([
                'title' => $data['title'],
                'owner_id' => $data['owner_id'] ?? null,
                'is_required' => $data['is_required'] ?? true,
                'position' => (int) $meeting->preparationItems()->max('position') + 1,
            ]);
            $this->meetings->record($meeting, 'prep_item_added', ['prep_item' => ['to' => $item->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Managers change anything; the item's owner may only tick it off or untick it.
     */
    public function updateItem(Meeting $meeting, MeetingPreparationItem $item, array $data): Meeting
    {
        $user = auth('api')->user();
        $this->assertNotCancelled($meeting);
        $isManager = $meeting->isManageableBy($user);
        $isOwner = $user->employee_id && $item->owner_id === $user->employee_id;
        $onlyTicking = array_keys($data) === ['is_done'];
        if (! $isManager && ! ($isOwner && $onlyTicking)) {
            throw new ApiException($isOwner
                ? 'As its owner you can only tick this item off.'
                : 'Only the organizer, chair, a meeting admin or the item\'s owner can change this.', 403);
        }
        if (array_key_exists('owner_id', $data)) {
            $this->assertOwner($data['owner_id'], $meeting);
        }

        DB::transaction(function () use ($meeting, $item, $data, $user) {
            $item->fill(array_intersect_key($data, array_flip(['title', 'owner_id', 'is_required'])));
            if (array_key_exists('is_done', $data) && (bool) $data['is_done'] !== $item->is_done) {
                $item->forceFill($data['is_done']
                    ? ['is_done' => true, 'done_at' => now(), 'done_by' => $user->id]
                    : ['is_done' => false, 'done_at' => null, 'done_by' => null]);
                $this->meetings->record($meeting, $data['is_done'] ? 'prep_item_done' : 'prep_item_reopened', ['prep_item' => ['to' => $item->title]]);
            }
            $item->save();
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function destroyItem(Meeting $meeting, MeetingPreparationItem $item): Meeting
    {
        $this->assertManageable($meeting);

        DB::transaction(function () use ($meeting, $item) {
            $item->delete();
            $this->meetings->record($meeting, 'prep_item_removed', ['prep_item' => ['from' => $item->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * @param  array<int, int>  $itemIds  every checklist item, in the new order
     */
    public function reorderItems(Meeting $meeting, array $itemIds): Meeting
    {
        $this->assertManageable($meeting);
        $current = $meeting->preparationItems()->pluck('id')->sort()->values()->all();
        $requested = collect($itemIds)->map(fn ($id) => (int) $id);
        if ($requested->sort()->values()->all() !== $current) {
            throw new ApiException('Send every checklist item of this meeting exactly once.', 422);
        }

        DB::transaction(fn () => $requested->each(fn (int $id, int $index) => $meeting->preparationItems()->whereKey($id)->update(['position' => $index + 1])));

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * @return array{level: string, label: string, percent: int, checks: array<int, array{code: string, label: string, passed: bool}>}|null
     */
    public function readiness(Meeting $meeting): ?array
    {
        if ($meeting->isCancelled()) {
            return null;
        }

        $agenda = $meeting->relationLoaded('agendaItems') ? $meeting->agendaItems : $meeting->agendaItems()->get();
        $prep = $meeting->relationLoaded('preparationItems') ? $meeting->preparationItems : $meeting->preparationItems()->get();
        $participants = $meeting->relationLoaded('participants') ? $meeting->participants : $meeting->participants()->get();
        $waiting = $participants->where('is_required', true)->where('rsvp', MeetingParticipant::RSVP_INVITED)->count();
        $minutes = (int) $agenda->sum('duration_minutes');

        $checks = [
            ['code' => 'agenda_set', 'label' => 'The agenda has items', 'passed' => $agenda->isNotEmpty()],
            ['code' => 'agenda_owned', 'label' => 'Every agenda item has an owner', 'passed' => $agenda->isNotEmpty() && $agenda->every(fn ($item) => $item->owner_id !== null)],
            ['code' => 'agenda_fits', 'label' => "The agenda fits the time ({$minutes} of {$meeting->durationMinutes()} min)", 'passed' => $minutes <= $meeting->durationMinutes()],
            ['code' => 'objectives_set', 'label' => 'Objectives are written down', 'passed' => filled($meeting->objectives)],
            ['code' => 'responses_in', 'label' => $waiting ? "{$waiting} required ".($waiting === 1 ? 'person has' : 'people have').' not answered' : 'Every required person has answered', 'passed' => $waiting === 0],
            ...$prep->where('is_required', true)->map(fn (MeetingPreparationItem $item) => [
                'code' => "prep_item:{$item->id}",
                'label' => $item->title,
                'passed' => $item->is_done,
            ])->values()->all(),
        ];

        $passed = collect($checks)->where('passed', true)->count();
        $percent = (int) floor($passed * 100 / count($checks));
        $level = $passed === count($checks) ? 'ready' : ($passed === 0 ? 'not_started' : 'in_progress');

        return [
            'level' => $level,
            'label' => ['ready' => 'Ready', 'in_progress' => 'Preparing', 'not_started' => 'Not prepared'][$level],
            'percent' => $percent,
            'checks' => $checks,
        ];
    }

    /**
     * The latest earlier, not cancelled occurrence of the same series.
     */
    public function previousOccurrence(Meeting $meeting): ?Meeting
    {
        if (! $meeting->series_id) {
            return null;
        }

        return Meeting::query()
            ->where('series_id', $meeting->series_id)
            ->where('starts_at', '<', $meeting->starts_at)
            ->where('status', '!=', Meeting::STATUS_CANCELLED)
            ->orderByDesc('starts_at')
            ->first();
    }

    /**
     * Unresolved action items of the previous occurrence, for review before
     * carrying them here. Items that became tasks are listed for information:
     * their task carries on, so they are never copied.
     *
     * @return array{previous: array<string, mixed>|null, items: array<int, array<string, mixed>>}
     */
    public function carryForwardCandidates(Meeting $meeting): array
    {
        $this->assertManageable($meeting);
        $previous = $this->previousOccurrence($meeting);
        if (! $previous || ! Meeting::accessible()->whereKey($previous->id)->exists()) {
            return ['previous' => null, 'items' => []];
        }

        $carried = $meeting->actionItems()->whereNotNull('carried_from_id')->pluck('carried_from_id')->all();
        $items = $this->unresolvedItems($previous);
        $visibleTaskIds = Task::accessible()->whereIn('tasks.id', $items->pluck('task_id')->filter()->all() ?: [0])->pluck('tasks.id')->all();

        return [
            'previous' => ['id' => $previous->id, 'code' => $previous->code, 'title' => $previous->title, 'starts_at' => $previous->starts_at->toIso8601String()],
            'items' => $items->map(fn (MeetingActionItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'assignee' => $item->assignee ? ['id' => $item->assignee->id, 'name' => $item->assignee->name] : null,
                'due_date' => $item->due_date?->toDateString(),
                'times_carried' => $this->timesCarried($item),
                'already_carried' => in_array($item->id, $carried, true),
                'can_carry' => ! $item->isConverted() && ! in_array($item->id, $carried, true),
                'task' => $item->task ? [
                    'code' => $item->task->code,
                    ...(in_array($item->task_id, $visibleTaskIds, true) ? ['id' => $item->task->id, 'title' => $item->task->title, 'status' => $item->task->status?->name] : []),
                ] : null,
            ])->values()->all(),
        ];
    }

    /**
     * Copy the chosen open items of the previous occurrence into this meeting,
     * at most once each. Repeating the request changes nothing.
     *
     * @param  array<int, int>  $itemIds
     * @return array{meeting: Meeting, carried: int, skipped: array<int, array{id: int, message: string}>}
     */
    public function carryForward(Meeting $meeting, array $itemIds): array
    {
        $this->assertManageable($meeting);
        MeetingMinutesService::assertEditable($meeting);
        $previous = $this->previousOccurrence($meeting);
        if (! $previous || ! Meeting::accessible()->whereKey($previous->id)->exists()) {
            throw new ApiException('This meeting has no earlier occurrence to carry items from.', 422);
        }

        $carried = 0;
        $skipped = [];
        DB::transaction(function () use ($meeting, $previous, $itemIds, &$carried, &$skipped) {
            Meeting::query()->whereKey($meeting->id)->lockForUpdate()->first();
            $open = $this->unresolvedItems($previous)->keyBy('id');
            $already = $meeting->actionItems()->whereNotNull('carried_from_id')->pluck('carried_from_id')->all();

            foreach (array_unique(array_map('intval', $itemIds)) as $id) {
                $source = $open->get($id);
                $reason = match (true) {
                    ! $source => 'It is not an open item of the previous meeting.',
                    $source->isConverted() => 'It is already a task; follow the task instead.',
                    in_array($id, $already, true) => 'It was already carried to this meeting.',
                    default => null,
                };
                if ($reason) {
                    $skipped[] = ['id' => $id, 'message' => $reason];

                    continue;
                }

                $meeting->actionItems()->create([
                    'title' => $source->title,
                    'assignee_id' => $source->assignee_id,
                    'due_date' => $source->due_date,
                    'carried_from_id' => $source->id,
                ]);
                $carried++;
                $this->meetings->record($meeting, 'action_carried', ['action_item' => ['to' => $source->title, 'from_meeting' => $previous->code]]);
            }
        });

        return ['meeting' => $this->meetings->showMeeting($meeting->refresh()), 'carried' => $carried, 'skipped' => $skipped];
    }

    /**
     * How many open, not yet carried items wait in the previous occurrence.
     */
    public function carryForwardCount(Meeting $meeting): int
    {
        $previous = $this->previousOccurrence($meeting);
        if (! $previous) {
            return 0;
        }

        $carried = $meeting->actionItems()->whereNotNull('carried_from_id')->pluck('carried_from_id')->all();

        return $this->unresolvedItems($previous)
            ->filter(fn (MeetingActionItem $item) => ! $item->isConverted() && ! in_array($item->id, $carried, true))
            ->count();
    }

    /**
     * Not converted, or converted to a task that is still open.
     *
     * @return Collection<int, MeetingActionItem>
     */
    private function unresolvedItems(Meeting $meeting): Collection
    {
        return $meeting->actionItems()
            ->with(['assignee:id,name', 'task.status:id,name,category'])
            ->get()
            ->filter(fn (MeetingActionItem $item) => ! $item->isConverted()
                || ($item->task && ! $item->task->isArchived() && ! in_array($item->task->status?->category, TaskStatus::CLOSED_CATEGORIES, true)))
            ->values();
    }

    private function timesCarried(MeetingActionItem $item): int
    {
        $count = 0;
        $parentId = $item->carried_from_id;
        while ($parentId && $count < 50) {
            $count++;
            $parentId = MeetingActionItem::whereKey($parentId)->value('carried_from_id');
        }

        return $count;
    }

    private function assertOwner(?int $ownerId, Meeting $meeting): void
    {
        if (! $ownerId || $meeting->participants()->where('employee_id', $ownerId)->exists()) {
            return;
        }

        if (! Employee::query()->where('is_active', true)->whereKey($ownerId)->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'The owner is inactive or outside your access.']);
        }
    }

    private function assertManageable(Meeting $meeting): void
    {
        if (! $meeting->isManageableBy(auth('api')->user())) {
            throw new ApiException('Only the organizer, chair or a meeting admin can change this meeting.', 403);
        }
        $this->assertNotCancelled($meeting);
    }

    private function assertNotCancelled(Meeting $meeting): void
    {
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
    }
}
