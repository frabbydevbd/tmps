<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Jobs\SyncMeetingCalendarEvent;
use App\Jobs\SyncMeetingConference;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingActivity;
use App\Models\Meeting\MeetingParticipant;
use App\Models\Meeting\MeetingSeries;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\User;
use App\Notifications\Meeting\MeetingNotification;
use App\Observers\MeetingObserver;
use App\Services\Meeting\Calendar\GoogleCalendarClient;
use App\Services\Workload\WorkloadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Scheduling: one-time and recurring meetings, participants, RSVP,
 * attendance, cancellation and conflict checks. Times are stored in UTC and
 * entered and shown in the meeting's timezone.
 */
final class MeetingService
{
    public const SCOPE_THIS = 'this';

    public const SCOPE_FOLLOWING = 'following';

    public const SCOPE_ALL = 'all';

    /**
     * Days ahead and behind that the personal meeting record covers by default.
     */
    public const MY_UPCOMING_DAYS = 14;

    public const MY_PAST_DAYS = 30;

    /**
     * Most meetings or action items one part of the personal record returns.
     */
    public const MY_MEETING_LIMIT = 100;

    /**
     * Fields whose changes are recorded in the meeting history.
     */
    private const TRACKED_FIELDS = ['title', 'type', 'purpose', 'objectives', 'pre_reading', 'notes', 'organizer_id', 'chair_id', 'project_id', 'location', 'online_url', 'visibility', 'starts_at', 'ends_at', 'timezone'];

    public function __construct(
        private readonly MeetingOccurrenceGenerator $generator,
        private readonly WorkloadService $workload,
        private readonly GoogleCalendarClient $calendar,
    ) {}

    public function getAllMeeting(array $data): LengthAwarePaginator
    {
        $meetings = Meeting::with($this->listRelations())
            ->accessible()
            ->dataFilter($data)
            ->orderBy('meetings.starts_at', ($data['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc')
            ->orderBy('meetings.id')
            ->paginate(min((int) ($data['paginate'] ?? config('app.paginate')), 500));

        $this->addAbilities($meetings->getCollection());

        return $meetings;
    }

    /**
     * Figures for the Meetings page header, for the signed-in person.
     *
     * @return array{today: int, this_week: int, pending_rsvp: int, open_action_items: int}
     */
    public function getSummary(array $data): array
    {
        $user = auth('api')->user();
        $timezone = $this->validTimezone($data['timezone'] ?? null);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $mine = fn () => Meeting::accessible()->dataFilter(['involvement' => 'mine']);
        $between = fn ($query, CarbonImmutable $from, CarbonImmutable $to) => $query
            ->where('meetings.starts_at', '<', $to->utc())->where('meetings.ends_at', '>', $from->utc());

        return [
            'today' => $between($mine(), $today, $today->addDay())->count(),
            'this_week' => $between($mine(), $today->startOfWeek(CarbonImmutable::MONDAY), $today->startOfWeek(CarbonImmutable::MONDAY)->addWeek())->count(),
            'pending_rsvp' => $user->employee_id ? MeetingParticipant::where('employee_id', $user->employee_id)
                ->where('rsvp', MeetingParticipant::RSVP_INVITED)
                ->whereHas('meeting', fn ($q) => $q->where('status', Meeting::STATUS_SCHEDULED)->where('starts_at', '>', now()))
                ->count() : 0,
            'open_action_items' => DB::table('meeting_action_items')
                ->whereNull('task_id')
                ->whereIn('meeting_id', $mine()->select('meetings.id'))
                ->count(),
        ];
    }

    /**
     * The signed-in person's meeting record: what is coming up, the meetings
     * they took part in recently with their attendance, and the open action
     * items they own. "Mine" means organizer, chair or participant.
     *
     * @return array{window: array<string, string>, upcoming: Collection<int, Meeting>, past: Collection<int, Meeting>, action_items: \Illuminate\Support\Collection<int, MeetingActionItem>, totals: array<string, int>}
     */
    public function getMyMeetingRecord(array $data): array
    {
        $user = auth('api')->user();
        $employeeId = $user->employee_id;
        $timezone = $this->validTimezone($data['timezone'] ?? null);
        $now = CarbonImmutable::now();
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $until = $today->addDays((int) ($data['upcoming_days'] ?? self::MY_UPCOMING_DAYS));
        $since = $today->subDays((int) ($data['past_days'] ?? self::MY_PAST_DAYS));
        $mine = fn () => Meeting::with($this->listRelations())
            ->withCount(['agendaItems', 'actionItems'])
            ->accessible()
            ->dataFilter(['involvement' => 'mine', 'with_cancelled' => 1]);

        $upcoming = $mine()
            ->where('meetings.ends_at', '>', $now)
            ->where('meetings.starts_at', '<', $until->utc())
            ->orderBy('meetings.starts_at')
            ->limit(self::MY_MEETING_LIMIT)
            ->get();
        $past = $mine()
            ->where('meetings.status', Meeting::STATUS_SCHEDULED)
            ->where('meetings.ends_at', '<=', $now)
            ->where('meetings.starts_at', '>=', $since->utc())
            ->orderByDesc('meetings.starts_at')
            ->limit(self::MY_MEETING_LIMIT)
            ->get();
        $this->addAbilities($upcoming);
        $this->addAbilities($past);

        $actionItems = $employeeId ? MeetingActionItem::query()
            ->with(['meeting:id,code,title,starts_at,timezone', 'task' => fn ($q) => $q->with('status:id,name,color,category')
                ->select('id', 'code', 'title', 'task_status_id', 'archived_at')])
            ->where('assignee_id', $employeeId)
            ->whereIn('meeting_id', Meeting::accessible()->select('meetings.id'))
            ->where(fn ($q) => $q->whereNull('task_id')
                ->orWhereHas('task', fn ($task) => $task->withoutGlobalScopes()->open()))
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(self::MY_MEETING_LIMIT)
            ->get() : collect();

        $visibleTaskIds = Task::accessible()->whereIn('tasks.id', $actionItems->pluck('task_id')->filter())->pluck('tasks.id')->all();
        $attendance = $past->map(fn (Meeting $meeting) => $meeting->participants->firstWhere('employee_id', $employeeId)?->attendance);
        $live = $upcoming->where('status', Meeting::STATUS_SCHEDULED);

        return [
            'window' => ['from' => $since->toDateString(), 'to' => $until->toDateString(), 'timezone' => $timezone],
            'upcoming' => $upcoming,
            'past' => $past,
            'action_items' => $actionItems->each(function (MeetingActionItem $item) use ($visibleTaskIds) {
                $item->taskIsVisible = $item->task_id !== null && in_array($item->task_id, $visibleTaskIds, true);
            }),
            'totals' => [
                'upcoming' => $live->count(),
                'today' => $live->filter(fn (Meeting $meeting) => $meeting->starts_at->lt($today->addDay()->utc()))->count(),
                'upcoming_minutes' => (int) $live->sum(fn (Meeting $meeting) => $meeting->durationMinutes()),
                'pending_rsvp' => $live->filter(fn (Meeting $meeting) => $meeting->participants
                    ->firstWhere('employee_id', $employeeId)?->rsvp === MeetingParticipant::RSVP_INVITED)->count(),
                'past' => $past->count(),
                'past_minutes' => (int) $past->sum(fn (Meeting $meeting) => $meeting->durationMinutes()),
                'attended' => $attendance->filter(fn ($value) => $value === 'attended')->count(),
                'apologies' => $attendance->filter(fn ($value) => $value === 'apologies')->count(),
                'no_show' => $attendance->filter(fn ($value) => $value === 'no_show')->count(),
                'open_action_items' => $actionItems->count(),
            ],
        ];
    }

    /**
     * The person's meetings on one local day: how many, how long, and the
     * next one still to come (or the one in progress).
     *
     * @return array{count: int, minutes: int, next: array<string, mixed>|null}
     */
    public function getMyDay(?string $timezone = null): array
    {
        $timezone = $this->validTimezone($timezone);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $meetings = Meeting::accessible()
            ->dataFilter(['involvement' => 'mine'])
            ->where('meetings.starts_at', '<', $today->addDay()->utc())
            ->where('meetings.ends_at', '>', $today->utc())
            ->orderBy('meetings.starts_at')
            ->get(['meetings.id', 'meetings.code', 'meetings.title', 'meetings.starts_at', 'meetings.ends_at', 'meetings.timezone', 'meetings.location', 'meetings.online_url']);
        $next = $meetings->first(fn (Meeting $meeting) => $meeting->ends_at->gt(now()));

        return [
            'count' => $meetings->count(),
            'minutes' => (int) $meetings->sum(fn (Meeting $meeting) => $meeting->durationMinutes()),
            'next' => $next ? [
                ...$next->only(['id', 'code', 'title', 'timezone', 'location', 'online_url']),
                'starts_at' => $next->starts_at->toIso8601String(),
                'ends_at' => $next->ends_at->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * Meetings the person took part in between two local dates, keyed by the
     * local date they started, with the person's role and attendance.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, array<string, mixed>>>
     */
    public function getMyPastMeetingsByDate(CarbonImmutable $from, CarbonImmutable $to, ?string $timezone = null): \Illuminate\Support\Collection
    {
        $timezone = $this->validTimezone($timezone);
        $employeeId = auth('api')->user()->employee_id;
        $start = CarbonImmutable::parse($from->toDateString(), $timezone)->startOfDay();
        $end = CarbonImmutable::parse($to->toDateString(), $timezone)->addDay()->startOfDay();

        return Meeting::accessible()
            ->with(['project:id,code,name', 'participants' => fn ($q) => $q->where('employee_id', $employeeId ?? 0)])
            ->dataFilter(['involvement' => 'mine'])
            ->where('meetings.starts_at', '>=', $start->utc())
            ->where('meetings.starts_at', '<', $end->utc())
            ->where('meetings.ends_at', '<=', now())
            ->orderBy('meetings.starts_at')
            ->get()
            ->map(fn (Meeting $meeting) => [
                ...$meeting->only(['id', 'code', 'title', 'timezone']),
                'starts_at' => $meeting->starts_at->toIso8601String(),
                'ends_at' => $meeting->ends_at->toIso8601String(),
                'duration_minutes' => $meeting->durationMinutes(),
                'project' => $meeting->project?->only(['id', 'code', 'name']),
                'role' => match (true) {
                    $meeting->organizer_id === $employeeId => 'organizer',
                    $meeting->chair_id === $employeeId => 'chair',
                    default => 'participant',
                },
                'attendance' => $meeting->participants->first()?->attendance,
                'local_date' => $meeting->starts_at->setTimezone($timezone)->toDateString(),
            ])
            ->groupBy('local_date');
    }

    /**
     * Create a meeting, or a recurring series with its first occurrences.
     *
     * @return array{meeting: Meeting, conflicts: array<int, array<string, mixed>>}
     */
    public function storeMeeting(array $data): array
    {
        $user = auth('api')->user();
        $data['organizer_id'] = isset($data['organizer_id']) ? (int) $data['organizer_id'] : $user->employee_id;
        if (! $data['organizer_id']) {
            throw ValidationException::withMessages(['organizer_id' => 'Choose who organizes this meeting.']);
        }

        $participants = $this->normalizeParticipants($data['participants'] ?? [], $data['organizer_id'], $data['chair_id'] ?? null);
        $this->assertAssignableEmployees(array_keys($participants));
        $organizer = Employee::withoutGlobalScopes()->findOrFail($data['organizer_id']);
        if (! $organizer->company_id) {
            throw ValidationException::withMessages(['organizer_id' => 'The organizer must belong to a company.']);
        }
        $this->assertProject($data['project_id'] ?? null);

        [$startsAt, $endsAt, $timezone] = $this->localWindow($data);
        // A request waits for answers; with nobody else invited there is nobody to ask.
        $others = count($participants) - 1;
        $asRequest = ! empty($data['request']) && $others > 0;
        $details = [
            ...array_intersect_key($data, array_flip(Meeting::TEMPLATE_FIELDS)),
            'organizer_id' => $data['organizer_id'],
            'visibility' => $data['visibility'] ?? Meeting::VISIBILITY_PARTICIPANTS,
            'type' => $data['type'] ?? 'meeting',
            ...($asRequest ? ['confirmation' => $others === 1 ? Meeting::CONFIRM_AUTO : Meeting::CONFIRM_ORGANIZER] : []),
        ];

        $rule = isset($data['recurrence']) ? $this->rule($data['recurrence'], $startsAt) : null;
        $windows = $rule
            ? $this->seriesWindows($rule, $startsAt->format('H:i'), (int) $startsAt->diffInMinutes($endsAt), $timezone)
            : [$startsAt->toDateString() => [$startsAt->utc(), $endsAt->utc()]];
        if (! $windows) {
            throw ValidationException::withMessages(['recurrence' => 'This rule does not produce any meetings.']);
        }

        $conflicts = $this->findConflicts(array_keys($participants), array_values($windows));
        $this->enforceConflictPolicy($conflicts);

        $first = DB::transaction(function () use ($details, $participants, $rule, $windows, $timezone, $organizer, $startsAt, $endsAt, $asRequest) {
            $series = null;
            if ($rule) {
                $series = MeetingSeries::create([
                    ...$rule,
                    'company_id' => $organizer->company_id,
                    'start_time' => $startsAt->format('H:i'),
                    'duration_minutes' => (int) $startsAt->diffInMinutes($endsAt),
                    'timezone' => $timezone,
                    'template' => [...$details, 'participants' => $this->participantTemplate($participants)],
                    'generated_until' => array_key_last($windows),
                    'is_request' => isset($details['confirmation']),
                ]);
            }

            $first = null;
            foreach ($windows as $date => [$start, $end]) {
                $meeting = $this->createOccurrence($details, $participants, $organizer->company_id, $start, $end, $timezone, $series, $series ? $date : null);
                $first ??= $meeting;
            }
            $this->record($first, $asRequest ? 'requested' : 'created', $series ? ['recurrence' => ['to' => $this->describeRule($series->rule())]] : null);

            return $first;
        });

        if ($asRequest) {
            app(MeetingRequestService::class)->announce($first);
        } else {
            $this->notify($first, array_keys($participants), MeetingNotification::INVITED, isSeries: (bool) $rule);
        }

        // Refreshed: the video call is created once the meeting is committed.
        return ['meeting' => $this->showMeeting($first->refresh()), 'conflicts' => $conflicts];
    }

    public function showMeeting(Meeting $meeting): Meeting
    {
        $meeting->load([
            ...$this->listRelations(),
            'series',
            'agendaItems.owner:id,name,code,image',
            'actionItems.assignee:id,name,code,image',
            'actionItems.task:id,code,title,task_status_id,due_date,assignee_id,archived_at',
            'actionItems.task.status:id,name,color,category',
            'actionItems.carriedFrom.meeting:id,code,starts_at',
            'actionItems.carriedTo.meeting:id,code,starts_at',
            'actionItems.deferrals.user:id,name',
            'actionItems.escalations',
            'preparationItems.owner:id,name,code,image',
            'preparationItems.doneBy:id,name,image,email',
            'decisions.owner:id,name,code,image',
            'decisions.task:id,code,title,task_status_id',
            'decisions.task.status:id,name,color,category',
            'risks.owner:id,name,code,image',
            'minutes',
        ]);
        app(MeetingOutcomeService::class)->addTaskVisibility($meeting->decisions);
        $this->addAbilities(new Collection([$meeting]));
        $preparation = app(MeetingPreparationService::class);
        $meeting->readiness = $preparation->readiness($meeting);
        $meeting->carryForwardCount = ($meeting->abilities['manage'] ?? false) ? $preparation->carryForwardCount($meeting) : null;
        $taskIds = $meeting->actionItems->pluck('task_id')->filter()->all();
        $meeting->visibleTaskIds = $taskIds ? Task::accessible()->whereIn('tasks.id', $taskIds)->pluck('tasks.id')->all() : [];

        return $meeting;
    }

    /**
     * Change one meeting, or for a series this and later occurrences or the
     * whole series from today. Past occurrences keep their history.
     *
     * @return array{meeting: Meeting, conflicts: array<int, array<string, mixed>>}
     */
    public function updateMeeting(array $data, Meeting $meeting): array
    {
        $user = auth('api')->user();
        $this->assertManageable($meeting, $user);
        $this->assertNotCancelled($meeting);

        $scope = $meeting->series_id ? ($data['scope'] ?? self::SCOPE_THIS) : self::SCOPE_THIS;
        if ($scope !== self::SCOPE_THIS) {
            return $this->updateSeries($data, $meeting, $scope);
        }

        $fields = array_intersect_key($data, array_flip([...Meeting::TEMPLATE_FIELDS, 'notes']));
        if (array_key_exists('notes', $fields) && $fields['notes'] !== $meeting->notes) {
            // The notes are the minutes' summary.
            MeetingMinutesService::assertEditable($meeting);
        }
        foreach (['organizer_id', 'chair_id', 'project_id'] as $column) {
            if (array_key_exists($column, $fields) && $fields[$column] !== null) {
                $fields[$column] = (int) $fields[$column];
            }
        }
        if (array_key_exists('project_id', $fields) && $fields['project_id'] !== $meeting->project_id) {
            $this->assertProject($fields['project_id']);
        }

        $timeChanged = isset($data['starts_at']) || isset($data['ends_at']) || isset($data['timezone']);
        if ($timeChanged) {
            [$startsAt, $endsAt, $timezone] = $this->localWindow([
                'starts_at' => $data['starts_at'] ?? $this->local($meeting->starts_at, $data['timezone'] ?? $meeting->timezone),
                'ends_at' => $data['ends_at'] ?? $this->local($meeting->ends_at, $data['timezone'] ?? $meeting->timezone),
                'timezone' => $data['timezone'] ?? $meeting->timezone,
            ]);
            $fields += ['starts_at' => $startsAt->utc(), 'ends_at' => $endsAt->utc(), 'timezone' => $timezone];
        }

        $organizerId = $fields['organizer_id'] ?? $meeting->organizer_id;
        $chairId = array_key_exists('chair_id', $fields) ? $fields['chair_id'] : $meeting->chair_id;
        $participants = array_key_exists('participants', $data)
            ? $this->normalizeParticipants($data['participants'], $organizerId, $chairId)
            : null;
        $currentIds = $meeting->participants()->pluck('employee_id')->all();
        $this->assertAssignableEmployees(array_diff(array_keys($participants ?? []), $currentIds));

        $conflicts = [];
        if ($timeChanged || $participants !== null) {
            $conflicts = $this->findConflicts(
                array_keys($participants ?? array_flip($currentIds)),
                [[$fields['starts_at'] ?? $meeting->starts_at, $fields['ends_at'] ?? $meeting->ends_at]],
                excludeIds: [$meeting->id],
            );
            $this->enforceConflictPolicy($conflicts);
        }

        $added = [];
        $rescheduled = false;
        DB::transaction(function () use ($meeting, $data, $fields, $participants, &$added, &$rescheduled) {
            $this->assertLockVersion($meeting, $data);

            $meeting->fill($fields);
            $rescheduled = $meeting->isDirty('starts_at') || $meeting->isDirty('ends_at');
            $changes = $this->trackedChanges($meeting);
            if ($meeting->series_id && $changes) {
                $meeting->is_exception = true;
            }
            $meeting->lock_version++;
            $meeting->save();

            if ($participants !== null) {
                [$added, $removed] = $this->syncParticipants($meeting, $participants);
                if ($added || $removed) {
                    $changes['participants'] = ['added' => $this->describeEmployees($added), 'removed' => $this->describeEmployees($removed)];
                }
            }

            if ($changes) {
                $this->record($meeting, $rescheduled ? 'rescheduled' : 'updated', $changes, $data['reason'] ?? null);
            }
        });

        if ($meeting->isRequested() && ($added || $rescheduled)) {
            // A request whose time moved is answered again; new people are asked.
            app(MeetingRequestService::class)->afterChange($meeting->refresh(), $rescheduled, $added);

            return ['meeting' => $this->showMeeting($meeting->refresh()), 'conflicts' => $conflicts];
        }
        if ($added) {
            $this->notify($meeting, $added, MeetingNotification::INVITED);
        }
        if ($rescheduled) {
            $this->notify($meeting, array_diff($meeting->participants()->pluck('employee_id')->all(), $added), MeetingNotification::UPDATED, $data['reason'] ?? null);
        }

        return ['meeting' => $this->showMeeting($meeting->refresh()), 'conflicts' => $conflicts];
    }

    /**
     * Cancel one meeting, or a series from this occurrence or from today. The
     * meetings stay in history with their reason.
     *
     * @return Meeting the meeting the request was made on
     */
    public function cancelMeeting(Meeting $meeting, array $data): Meeting
    {
        $user = auth('api')->user();
        $this->assertManageable($meeting, $user);
        $this->assertNotCancelled($meeting);
        if ($meeting->isRequested()) {
            // Withdrawing a request closes it as a whole; it was never on calendars.
            return app(MeetingRequestService::class)->close($meeting, $data['reason'] ?? 'Withdrawn by the organizer.', $user);
        }

        $scope = $meeting->series_id ? ($data['scope'] ?? self::SCOPE_THIS) : self::SCOPE_THIS;
        $reason = $data['reason'] ?? null;

        $cancelled = DB::transaction(function () use ($meeting, $scope, $reason) {
            $targets = collect([$meeting]);
            if ($scope !== self::SCOPE_THIS) {
                $series = MeetingSeries::lockForUpdate()->findOrFail($meeting->series_id);
                $from = $scope === self::SCOPE_FOLLOWING ? $meeting->starts_at : now();
                $targets = $series->meetings()
                    ->where('status', Meeting::STATUS_SCHEDULED)
                    ->where('starts_at', '>=', $from->min($meeting->starts_at))
                    ->get();
                $lastKept = $scope === self::SCOPE_FOLLOWING
                    ? CarbonImmutable::instance($meeting->occurrence_date)->subDay()
                    : CarbonImmutable::today($series->timezone)->subDay();
                $series->update([
                    'end_type' => 'until',
                    'end_date' => $lastKept->max(CarbonImmutable::instance($series->start_date)->subDay())->toDateString(),
                    'ended_at' => now(),
                ]);
            }

            foreach ($targets as $target) {
                $target->forceFill([
                    'status' => Meeting::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                    'is_exception' => (bool) $target->series_id,
                ])->save();
                $this->record($target, 'cancelled', $scope !== self::SCOPE_THIS ? ['scope' => ['to' => $scope]] : null, $reason);
            }

            return $targets;
        });

        $this->notify($meeting, $meeting->participants()->pluck('employee_id')->all(), MeetingNotification::CANCELLED, $reason, isSeries: $cancelled->count() > 1);

        return $this->showMeeting($meeting->refresh());
    }

    /**
     * The signed-in person answers for this meeting or, in a series, also
     * for its later occurrences.
     */
    public function respond(Meeting $meeting, array $data): Meeting
    {
        $employeeId = auth('api')->user()->employee_id;
        $this->assertNotCancelled($meeting);
        if ($meeting->ends_at->isPast()) {
            throw new ApiException('This meeting is over; it no longer takes responses.', 422);
        }

        $participant = $employeeId ? $meeting->participants()->where('employee_id', $employeeId)->first() : null;
        if (! $participant) {
            throw new ApiException('Only invited people can respond to this meeting.', 403);
        }

        DB::transaction(function () use ($meeting, $data, $participant, $employeeId) {
            $rows = collect([$participant]);
            if ($meeting->isRequested() && $meeting->series_id) {
                // A request is answered once for the whole series.
                $rows = MeetingParticipant::where('employee_id', $employeeId)
                    ->whereHas('meeting', fn ($q) => $q->where('series_id', $meeting->series_id)->where('status', Meeting::STATUS_REQUESTED))
                    ->get();
            } elseif ($meeting->series_id && ($data['scope'] ?? self::SCOPE_THIS) === self::SCOPE_FOLLOWING) {
                $rows = MeetingParticipant::where('employee_id', $employeeId)
                    ->whereHas('meeting', fn ($q) => $q->where('series_id', $meeting->series_id)
                        ->where('status', Meeting::STATUS_SCHEDULED)
                        ->where('starts_at', '>=', $meeting->starts_at))
                    ->get();
            }

            foreach ($rows as $row) {
                $from = $row->rsvp;
                $row->update(['rsvp' => $data['response'], 'rsvp_note' => $data['note'] ?? null, 'responded_at' => now()]);
                $this->record($row->meeting, 'responded', [
                    'rsvp' => ['from' => $from, 'to' => $data['response'], 'employee' => $this->describeEmployees([$employeeId])[0] ?? null],
                ], $data['note'] ?? null);
            }
        });

        if ($meeting->isRequested()) {
            app(MeetingRequestService::class)->afterAnswer($meeting->refresh(), $employeeId, $data['response'], $data['note'] ?? null);
        }

        return $this->showMeeting($meeting->refresh());
    }

    /**
     * Organizers record who attended once the meeting has started.
     */
    public function recordAttendance(Meeting $meeting, array $data): Meeting
    {
        $this->assertManageable($meeting, auth('api')->user());
        $this->assertNotCancelled($meeting);
        if ($meeting->starts_at->isFuture()) {
            throw new ApiException('Attendance can be recorded once the meeting has started.', 422);
        }

        DB::transaction(function () use ($meeting, $data) {
            $rows = $meeting->participants()->get()->keyBy('employee_id');
            $changes = [];
            foreach ($data['entries'] as $entry) {
                $row = $rows->get((int) $entry['employee_id']);
                if (! $row) {
                    throw ValidationException::withMessages(['entries' => 'Attendance can only be recorded for participants.']);
                }
                if ($row->attendance !== ($entry['attendance'] ?? null)) {
                    $changes[] = ['employee_id' => $row->employee_id, 'from' => $row->attendance, 'to' => $entry['attendance'] ?? null];
                    $row->update(['attendance' => $entry['attendance'] ?? null]);
                }
            }
            if ($changes) {
                $names = collect($this->describeEmployees(array_column($changes, 'employee_id')))->keyBy('id');
                $this->record($meeting, 'attendance', ['attendance' => array_map(fn (array $change) => [
                    ...$change,
                    'name' => $names[$change['employee_id']]['name'] ?? null,
                ], $changes)]);
            }
        });

        return $this->showMeeting($meeting->refresh());
    }

    /**
     * Overlaps for the given people and time windows, without saving
     * anything. Meetings the user may not see are shown as "Busy".
     *
     * @return array<int, array<string, mixed>>
     */
    public function previewConflicts(array $data): array
    {
        $user = auth('api')->user();
        $organizerId = isset($data['organizer_id']) ? (int) $data['organizer_id'] : $user->employee_id;
        $participants = $this->normalizeParticipants($data['participants'] ?? [], $organizerId, $data['chair_id'] ?? null);
        [$startsAt, $endsAt, $timezone] = $this->localWindow($data);

        $windows = isset($data['recurrence'])
            ? array_values($this->seriesWindows($this->rule($data['recurrence'], $startsAt), $startsAt->format('H:i'), (int) $startsAt->diffInMinutes($endsAt), $timezone))
            : [[$startsAt->utc(), $endsAt->utc()]];

        $exclude = isset($data['meeting_id']) ? Meeting::accessible()->whereKey($data['meeting_id'])->first() : null;

        return $this->findConflicts(
            array_keys($participants),
            $windows,
            excludeIds: $exclude ? [$exclude->id] : [],
            excludeSeriesId: $exclude && ($data['scope'] ?? self::SCOPE_THIS) !== self::SCOPE_THIS ? $exclude->series_id : null,
        );
    }

    /**
     * How free each person is for a proposed slot, for the invite picker.
     * A meeting overlapping the slot makes them "in_meeting"; otherwise their
     * open tasks that day (estimates spread over working days, as on Team
     * Workload) decide between "over", "busy" and "available", and a day
     * outside their schedule is "off". Only counts are returned for tasks,
     * and meetings the user may not see are shown as "Busy".
     *
     * @return array<int, array<string, mixed>>
     */
    public function availability(array $data): array
    {
        [$startsAt, $endsAt] = $this->localWindow($data);
        $date = $startsAt->startOfDay();

        // Company and branch scopes limit this to people the user may see.
        $employees = Employee::query()->whereIn('id', array_unique(array_map('intval', $data['employee_ids'])))->get(['id', 'name']);
        if ($employees->isEmpty()) {
            return [];
        }
        $ids = $employees->pluck('id')->all();

        $exclude = isset($data['meeting_id']) ? Meeting::accessible()->whereKey($data['meeting_id'])->value('id') : null;
        $meetings = collect($this->findConflicts($ids, [[$startsAt->utc(), $endsAt->utc()]], excludeIds: array_filter([$exclude])))
            ->groupBy('employee.id');

        $workload = $this->workload->summarize($employees, $date, $date);

        $dueThatDay = Task::query()->open()
            ->whereIn('tasks.assignee_id', $ids)
            ->whereDate('tasks.due_date', $date->toDateString())
            ->toBase()
            ->selectRaw('tasks.assignee_id, count(*) as total')
            ->groupBy('tasks.assignee_id')
            ->pluck('total', 'assignee_id');

        return $employees->map(function (Employee $employee) use ($meetings, $workload, $dueThatDay) {
            $day = $workload[$employee->id];
            $overlaps = $meetings->get($employee->id, collect())->pluck('meeting')->values();

            return [
                'employee_id' => $employee->id,
                'status' => $overlaps->isNotEmpty() ? 'in_meeting' : match ($day['status']) {
                    'off' => 'off',
                    'over' => 'over',
                    'busy' => 'busy',
                    default => 'available',
                },
                'meetings' => $overlaps->all(),
                'tasks' => [
                    'count' => $day['task_count'],
                    'due_count' => (int) ($dueThatDay[$employee->id] ?? 0),
                    'overdue_count' => $day['overdue_count'],
                    'assigned_minutes' => $day['assigned_minutes'],
                    'capacity_minutes' => $day['capacity_minutes'],
                    'load_percent' => $day['load_percent'],
                ],
            ];
        })->values()->all();
    }

    /**
     * Run the meeting's video call sync now, for example after fixing
     * credentials, and return the meeting with the result.
     */
    public function syncConference(Meeting $meeting): Meeting
    {
        $this->assertManageable($meeting, auth('api')->user());
        if (! $meeting->conference_provider && ! $meeting->conference_external_provider) {
            throw new ApiException('This meeting does not use Zoom or Google Meet.', 422);
        }

        SyncMeetingConference::dispatchSync($meeting->id);

        return $this->showMeeting($meeting->refresh());
    }

    /**
     * Run the meeting's Google Calendar sync now, for example after a
     * failure, and return the meeting with the result.
     */
    public function syncCalendar(Meeting $meeting): Meeting
    {
        $this->assertManageable($meeting, auth('api')->user());
        if (! $this->calendar->syncsMeetings()) {
            throw new ApiException('Google Calendar is not set up yet. Ask an administrator to add its credentials.', 422);
        }
        if (! $meeting->needsCalendarEvent() && ! $meeting->calendar_event_id) {
            throw new ApiException('This meeting has no calendar event of its own.', 422);
        }

        SyncMeetingCalendarEvent::dispatchSync($meeting->id);

        return $this->showMeeting($meeting->refresh());
    }

    public function getMeetingActivities(Meeting $meeting, array $data): LengthAwarePaginator
    {
        return $meeting->activities()
            ->with('user:id,name,image,email')
            ->latest('id')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    /**
     * Keep open-ended series generated up to the horizon. Safe to run often.
     */
    public function extendOpenSeries(): int
    {
        $created = 0;
        $horizon = now()->addDays(MeetingSeries::HORIZON_DAYS)->toDateString();
        MeetingSeries::whereNull('ended_at')
            ->where('end_type', 'never')
            ->where(fn ($q) => $q->whereNull('generated_until')->orWhere('generated_until', '<', $horizon))
            ->each(function (MeetingSeries $series) use (&$created) {
                $created += DB::transaction(fn () => $this->reconcile(MeetingSeries::lockForUpdate()->find($series->id), CarbonImmutable::parse($series->generated_until ?? $series->start_date)->addDay()));
            });

        return $created;
    }

    /**
     * Remind people shortly before a meeting starts, once per meeting.
     */
    public function sendReminders(int $minutesAhead = 15): int
    {
        $sent = 0;
        Meeting::where('status', Meeting::STATUS_SCHEDULED)
            ->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes($minutesAhead)])
            ->each(function (Meeting $meeting) use (&$sent) {
                $meeting->forceFill(['reminder_sent_at' => now()])->saveQuietly();
                $this->notify($meeting, $meeting->participants()->where('rsvp', '!=', 'declined')->pluck('employee_id')->all(), MeetingNotification::REMINDER, actorEmployeeId: 0);
                $sent++;
            });

        return $sent;
    }

    // Series -------------------------------------------------------------------

    /**
     * "This and following" splits the series at this occurrence; "all"
     * changes the series itself from today. Either way the affected future
     * occurrences are regenerated in place, keeping each person's response.
     *
     * @return array{meeting: Meeting, conflicts: array<int, array<string, mixed>>}
     */
    private function updateSeries(array $data, Meeting $meeting, string $scope): array
    {
        $series = $meeting->series;
        if ($series->ended_at && $series->meetings()->where('starts_at', '>=', now())->where('status', Meeting::STATUS_SCHEDULED)->doesntExist()) {
            throw new ApiException('This series has ended. Edit single meetings instead.', 422);
        }

        $template = $series->template;
        foreach (Meeting::TEMPLATE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $template[$field] = in_array($field, ['organizer_id', 'chair_id', 'project_id'], true) && $data[$field] !== null ? (int) $data[$field] : $data[$field];
            }
        }
        if (($template['project_id'] ?? null) !== ($series->template['project_id'] ?? null)) {
            $this->assertProject($template['project_id'] ?? null);
        }

        $timezone = $data['timezone'] ?? $series->timezone;
        [$startsAt, $endsAt] = $this->localWindow([
            'starts_at' => $data['starts_at'] ?? $this->local($meeting->starts_at, $timezone),
            'ends_at' => $data['ends_at'] ?? $this->local($meeting->ends_at, $timezone),
            'timezone' => $timezone,
        ]);

        $participants = array_key_exists('participants', $data)
            ? $this->normalizeParticipants($data['participants'], $template['organizer_id'], $template['chair_id'] ?? null)
            : $this->participantsFromTemplate($series->template['participants'] ?? [], $template['organizer_id'], $template['chair_id'] ?? null);
        $this->assertAssignableEmployees(array_diff(array_keys($participants), array_column($series->template['participants'] ?? [], 'employee_id')));
        $template['participants'] = $this->participantTemplate($participants);

        $anchorDate = $scope === self::SCOPE_FOLLOWING ? CarbonImmutable::instance($meeting->occurrence_date) : CarbonImmutable::today($series->timezone);
        $ruleInput = $data['recurrence'] ?? [...$series->rule(), 'end_type' => $series->end_type];
        $rule = $this->rule($ruleInput, $scope === self::SCOPE_FOLLOWING ? $startsAt : CarbonImmutable::parse($series->start_date->toDateString().' '.$startsAt->format('H:i'), $timezone));

        $windows = array_filter(
            $this->seriesWindows($rule, $startsAt->format('H:i'), (int) $startsAt->diffInMinutes($endsAt), $timezone),
            fn (string $date) => $date >= $anchorDate->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );
        $conflicts = $this->findConflicts(array_keys($participants), array_values($windows), excludeSeriesId: $series->id);
        $this->enforceConflictPolicy($conflicts);

        $target = DB::transaction(function () use ($data, $meeting, $series, $scope, $template, $rule, $startsAt, $endsAt, $timezone, $anchorDate) {
            $series = MeetingSeries::lockForUpdate()->findOrFail($series->id);
            $this->assertLockVersion($meeting, $data);

            $hasEarlier = $series->meetings()->where('occurrence_date', '<', $anchorDate->toDateString())->exists();
            if ($scope === self::SCOPE_FOLLOWING && $hasEarlier) {
                // Split: the old series stops before this occurrence and a new one takes over.
                $newSeries = MeetingSeries::create([
                    ...$rule,
                    'company_id' => $series->company_id,
                    'start_time' => $startsAt->format('H:i'),
                    'duration_minutes' => (int) $startsAt->diffInMinutes($endsAt),
                    'timezone' => $timezone,
                    'template' => $template,
                ]);
                $series->meetings()->where('occurrence_date', '>=', $anchorDate->toDateString())
                    ->update(['series_id' => $newSeries->id]);
                $series->update(['end_type' => 'until', 'end_date' => $anchorDate->subDay()->toDateString(), 'ended_at' => now()]);
                $series = $newSeries;
            } else {
                $series->update([
                    ...$rule,
                    'start_date' => $scope === self::SCOPE_FOLLOWING ? $rule['start_date'] : $series->start_date,
                    'start_time' => $startsAt->format('H:i'),
                    'duration_minutes' => (int) $startsAt->diffInMinutes($endsAt),
                    'timezone' => $timezone,
                    'template' => $template,
                    'ended_at' => null,
                ]);
            }

            $this->reconcile($series, $anchorDate, regenerate: true);
            $target = $series->meetings()->where('status', Meeting::STATUS_SCHEDULED)
                ->where('occurrence_date', '>=', $anchorDate->toDateString())
                ->orderBy('occurrence_date')->first() ?? $meeting;
            $this->record($target, 'series_updated', [
                'scope' => ['to' => $scope],
                'recurrence' => ['to' => $this->describeRule($series->rule())],
            ], $data['reason'] ?? null);

            return $target;
        });

        $this->notify($target, array_column($template['participants'], 'employee_id'), MeetingNotification::UPDATED, $data['reason'] ?? null, isSeries: true);

        return ['meeting' => $this->showMeeting($target->refresh()), 'conflicts' => $conflicts];
    }

    /**
     * Bring the series' scheduled, non-exception occurrences from $from on in
     * line with its rule and template: update matching dates in place, add
     * missing ones and remove dates the rule no longer produces.
     *
     * @return int occurrences created
     */
    private function reconcile(MeetingSeries $series, CarbonImmutable $from, bool $regenerate = false): int
    {
        $windows = array_filter(
            $this->seriesWindows($series->rule(), $series->start_time, $series->duration_minutes, $series->timezone),
            fn (string $date) => $date >= $from->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );

        $existing = Meeting::where('series_id', $series->id)
            ->where('occurrence_date', '>=', $from->toDateString())
            ->get()
            ->keyBy(fn (Meeting $meeting) => $meeting->occurrence_date->toDateString());

        $template = $series->template;
        $details = array_intersect_key($template, array_flip(Meeting::TEMPLATE_FIELDS));
        $participants = $this->participantsFromTemplate($template['participants'] ?? [], $template['organizer_id'], $template['chair_id'] ?? null);

        $created = 0;
        foreach ($windows as $date => [$start, $end]) {
            $meeting = $existing->get($date);
            if (! $meeting) {
                $this->createOccurrence($details, $participants, $series->company_id, $start, $end, $series->timezone, $series, $date);
                $created++;
            } elseif ($regenerate && ! $meeting->is_exception && $meeting->status === Meeting::STATUS_SCHEDULED && $meeting->starts_at->isFuture()) {
                $meeting->fill([...$details, 'starts_at' => $start, 'ends_at' => $end, 'timezone' => $series->timezone]);
                $meeting->lock_version++;
                $meeting->save();
                $this->syncParticipants($meeting, $participants);
            }
        }

        if ($regenerate) {
            $existing->filter(fn (Meeting $meeting, string $date) => ! isset($windows[$date])
                && ! $meeting->is_exception
                && $meeting->status === Meeting::STATUS_SCHEDULED
                && $meeting->starts_at->isFuture())
                ->each(fn (Meeting $meeting) => $meeting->delete());
        }

        $series->update(['generated_until' => array_key_last($windows) ?? $series->generated_until]);

        return $created;
    }

    /**
     * @param  array{frequency: string, interval: int, weekdays: array<int, int>|null, start_date: string, end_type: string, end_date: ?string, max_occurrences: ?int}  $rule
     * @return array<string, array{0: CarbonImmutable, 1: CarbonImmutable}> keyed by local date
     */
    private function seriesWindows(array $rule, string $startTime, int $durationMinutes, string $timezone): array
    {
        $until = match ($rule['end_type']) {
            'until' => CarbonImmutable::parse($rule['end_date']),
            'count' => CarbonImmutable::parse($rule['start_date'])->addYears(5),
            default => CarbonImmutable::today($timezone)->max(CarbonImmutable::parse($rule['start_date']))->addDays(MeetingSeries::HORIZON_DAYS),
        };

        $windows = [];
        foreach ($this->generator->dates($rule, $until) as $date) {
            $windows[$date] = $this->generator->window($date, $startTime, $durationMinutes, $timezone);
        }

        return $windows;
    }

    /**
     * @return array{frequency: string, interval: int, weekdays: array<int, int>|null, start_date: string, end_type: string, end_date: ?string, max_occurrences: ?int}
     */
    private function rule(array $input, CarbonImmutable $startsAt): array
    {
        $endType = $input['end_type'] ?? 'never';
        $weekdays = $input['frequency'] === 'weekly'
            ? array_values(array_unique(array_map('intval', $input['weekdays'] ?? []))) ?: [$startsAt->dayOfWeekIso]
            : null;

        $rule = [
            'frequency' => $input['frequency'],
            'interval' => max(1, (int) ($input['interval'] ?? 1)),
            'weekdays' => $weekdays,
            'start_date' => $startsAt->toDateString(),
            'end_type' => $endType,
            'end_date' => $endType === 'until' ? $input['end_date'] : null,
            'max_occurrences' => $endType === 'count' ? (int) $input['max_occurrences'] : null,
        ];

        if ($rule['end_date'] && $rule['end_date'] < $rule['start_date']) {
            throw ValidationException::withMessages(['recurrence.end_date' => 'The series cannot end before it starts.']);
        }

        return $rule;
    }

    private function describeRule(array $rule): string
    {
        $unit = ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month'][$rule['frequency']];
        $text = $rule['interval'] > 1 ? "Every {$rule['interval']} {$unit}s" : 'Every '.$unit;
        if ($rule['frequency'] === 'weekly' && $rule['weekdays']) {
            $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
            $text .= ' on '.implode(', ', array_map(fn (int $day) => $names[$day], $rule['weekdays']));
        }

        return $text.match ($rule['end_type']) {
            'until' => ' until '.$rule['end_date'],
            'count' => ", {$rule['max_occurrences']} times",
            default => '',
        };
    }

    // Occurrences and participants ----------------------------------------------

    /**
     * @param  array<int, array{is_required: bool, rsvp?: string}>  $participants  keyed by employee id
     */
    private function createOccurrence(array $details, array $participants, int $companyId, CarbonImmutable $start, CarbonImmutable $end, string $timezone, ?MeetingSeries $series, ?string $date): Meeting
    {
        // New meetings of a request (or of a series still waiting for confirmation) are requests too.
        $isRequest = $series ? $series->is_request : isset($details['confirmation']);
        $meeting = Meeting::create([
            ...$details,
            'company_id' => $companyId,
            'series_id' => $series?->id,
            'occurrence_date' => $date,
            'starts_at' => $start,
            'ends_at' => $end,
            'timezone' => $timezone,
            'status' => $isRequest ? Meeting::STATUS_REQUESTED : Meeting::STATUS_SCHEDULED,
            'confirmation' => $isRequest ? ($details['confirmation'] ?? $series?->template['confirmation'] ?? Meeting::CONFIRM_ORGANIZER) : null,
            'requested_at' => $isRequest ? now() : null,
        ]);
        $meeting->forceFill(['code' => Meeting::codeFor($meeting->id)])->saveQuietly();
        $this->syncParticipants($meeting, $participants);

        return $meeting;
    }

    /**
     * Add, update and remove participants, keeping existing responses.
     *
     * @param  array<int, array{is_required: bool, rsvp?: string}>  $participants
     * @return array{0: array<int, int>, 1: array<int, int>} added and removed employee ids
     */
    private function syncParticipants(Meeting $meeting, array $participants): array
    {
        $current = $meeting->participants()->get()->keyBy('employee_id');
        $added = [];
        foreach ($participants as $employeeId => $participant) {
            $row = $current->get($employeeId);
            if (! $row) {
                $meeting->participants()->create([
                    'employee_id' => $employeeId,
                    'is_required' => $participant['is_required'],
                    'rsvp' => $participant['rsvp'] ?? MeetingParticipant::RSVP_INVITED,
                    'responded_at' => isset($participant['rsvp']) ? now() : null,
                ]);
                $added[] = $employeeId;
            } elseif ($row->is_required !== $participant['is_required']) {
                $row->update(['is_required' => $participant['is_required']]);
            }
        }

        $removed = $current->keys()->diff(array_keys($participants))->values()->all();
        if ($removed) {
            $meeting->participants()->whereIn('employee_id', $removed)->delete();
        }

        // Google Meet calls and calendar events invite participants as guests.
        if (($added || $removed) && ! $meeting->wasRecentlyCreated) {
            if ($meeting->conference_provider === 'google_meet') {
                MeetingObserver::queueSync($meeting);
            }
            MeetingObserver::queueCalendarSync($meeting);
        }

        return [$added, $removed];
    }

    /**
     * The organizer always takes part and has accepted; the chair is required.
     *
     * @param  array<int, array{employee_id: int|string, is_required?: bool}>  $input
     * @return array<int, array{is_required: bool, rsvp?: string}> keyed by employee id
     */
    private function normalizeParticipants(array $input, int $organizerId, int|string|null $chairId): array
    {
        $participants = [];
        foreach ($input as $row) {
            $participants[(int) $row['employee_id']] = ['is_required' => (bool) ($row['is_required'] ?? true)];
        }
        if ($chairId) {
            $participants[(int) $chairId] = ['is_required' => true];
        }
        $participants[$organizerId] = ['is_required' => true, 'rsvp' => 'accepted'];

        return $participants;
    }

    /**
     * @param  array<int, array{is_required: bool, rsvp?: string}>  $participants
     * @return array<int, array{employee_id: int, is_required: bool}>
     */
    private function participantTemplate(array $participants): array
    {
        return array_map(
            fn (int $employeeId, array $participant) => ['employee_id' => $employeeId, 'is_required' => $participant['is_required']],
            array_keys($participants),
            $participants,
        );
    }

    /**
     * @return array<int, array{is_required: bool, rsvp?: string}>
     */
    private function participantsFromTemplate(array $rows, int $organizerId, ?int $chairId): array
    {
        return $this->normalizeParticipants($rows, $organizerId, $chairId);
    }

    // Conflicts ---------------------------------------------------------------

    /**
     * Scheduled meetings of these people (not declined) that overlap any
     * window. Checks at most the first 30 windows of a series.
     *
     * @param  array<int, int>  $employeeIds
     * @param  array<int, array{0: \DateTimeInterface, 1: \DateTimeInterface}>  $windows
     * @param  array<int, int>  $excludeIds
     * @return array<int, array<string, mixed>>
     */
    private function findConflicts(array $employeeIds, array $windows, array $excludeIds = [], ?int $excludeSeriesId = null): array
    {
        $employeeIds = array_values(array_unique(array_filter($employeeIds)));
        $windows = array_slice($windows, 0, 30);
        if (! $employeeIds || ! $windows) {
            return [];
        }

        $rows = DB::table('meeting_participants')
            ->join('meetings', 'meetings.id', '=', 'meeting_participants.meeting_id')
            ->whereIn('meeting_participants.employee_id', $employeeIds)
            ->where('meeting_participants.rsvp', '!=', 'declined')
            // Open requests hold the time too, so double booking shows early.
            ->whereIn('meetings.status', [Meeting::STATUS_SCHEDULED, Meeting::STATUS_REQUESTED])
            ->when($excludeIds, fn ($q) => $q->whereNotIn('meetings.id', $excludeIds))
            ->when($excludeSeriesId, fn ($q) => $q->where(fn ($sq) => $sq->whereNull('meetings.series_id')->orWhere('meetings.series_id', '!=', $excludeSeriesId)))
            ->where(function ($q) use ($windows) {
                foreach ($windows as [$start, $end]) {
                    $q->orWhere(fn ($w) => $w->where('meetings.starts_at', '<', $end)->where('meetings.ends_at', '>', $start));
                }
            })
            ->orderBy('meetings.starts_at')
            ->limit(50)
            ->get(['meeting_participants.employee_id', 'meetings.id', 'meetings.title', 'meetings.starts_at', 'meetings.ends_at', 'meetings.timezone', 'meetings.status']);

        if ($rows->isEmpty()) {
            return [];
        }

        $visibleIds = Meeting::accessible()->whereIn('meetings.id', $rows->pluck('id')->unique())->pluck('meetings.id')->all();
        $names = Employee::withoutGlobalScopes()->whereIn('id', $rows->pluck('employee_id')->unique())->pluck('name', 'id');

        return $rows->map(fn (object $row) => [
            'employee' => ['id' => (int) $row->employee_id, 'name' => $names[$row->employee_id] ?? null],
            'is_request' => $row->status === Meeting::STATUS_REQUESTED,
            'meeting' => in_array($row->id, $visibleIds) ? [
                'id' => (int) $row->id,
                'title' => $row->title,
                'starts_at' => CarbonImmutable::parse($row->starts_at, 'UTC')->toIso8601String(),
                'ends_at' => CarbonImmutable::parse($row->ends_at, 'UTC')->toIso8601String(),
                'timezone' => $row->timezone,
            ] : [
                'id' => null,
                'title' => 'Busy',
                'starts_at' => CarbonImmutable::parse($row->starts_at, 'UTC')->toIso8601String(),
                'ends_at' => CarbonImmutable::parse($row->ends_at, 'UTC')->toIso8601String(),
                'timezone' => null,
            ],
        ])->values()->all();
    }

    /**
     * Policy "warn" (default) saves and reports conflicts; "block" refuses.
     */
    private function enforceConflictPolicy(array $conflicts): void
    {
        if ($conflicts && config('meetings.conflict_policy') === 'block') {
            throw ValidationException::withMessages(['starts_at' => 'Some participants already have a meeting at this time.']);
        }
    }

    // Helpers -----------------------------------------------------------------

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} local start, local end, timezone
     */
    private function localWindow(array $data): array
    {
        $timezone = $this->validTimezone($data['timezone'] ?? null);
        $startsAt = CarbonImmutable::parse($data['starts_at'], $timezone);
        $endsAt = CarbonImmutable::parse($data['ends_at'], $timezone);
        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages(['ends_at' => 'The meeting must end after it starts.']);
        }
        if ($startsAt->diffInHours($endsAt) > 24) {
            throw ValidationException::withMessages(['ends_at' => 'A meeting can last at most 24 hours.']);
        }

        return [$startsAt, $endsAt, $timezone];
    }

    private function local(\DateTimeInterface $moment, string $timezone): string
    {
        return CarbonImmutable::instance($moment)->setTimezone($timezone)->format('Y-m-d H:i');
    }

    private function validTimezone(?string $timezone): string
    {
        return $timezone && in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : config('app.timezone');
    }

    private function assertProject(int|string|null $projectId): void
    {
        if (! $projectId) {
            return;
        }

        $project = Project::accessible()->find($projectId);
        if (! $project || $project->isArchived()) {
            throw ValidationException::withMessages(['project_id' => 'The selected project was not found or is archived.']);
        }
    }

    /**
     * Active employees inside the user's company and branch scope.
     *
     * @param  array<int, int|string>  $employeeIds
     */
    private function assertAssignableEmployees(array $employeeIds): void
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if (! $employeeIds) {
            return;
        }

        if (Employee::query()->where('is_active', true)->whereIn('id', $employeeIds)->count() !== count($employeeIds)) {
            throw new ApiException('One or more selected people are inactive or outside your access.', 422);
        }
    }

    private function assertLockVersion(Meeting $meeting, array $data): void
    {
        $locked = Meeting::lockForUpdate()->findOrFail($meeting->id);
        if (isset($data['lock_version']) && $locked->lock_version !== (int) $data['lock_version']) {
            throw new ApiException('This meeting was changed by someone else. Reload it and try again.', 409);
        }
    }

    private function assertManageable(Meeting $meeting, User $user): void
    {
        if (! $meeting->isManageableBy($user)) {
            throw new ApiException('Only the organizer, chair or a meeting admin can change this meeting.', 403);
        }
    }

    private function assertNotCancelled(Meeting $meeting): void
    {
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
    }

    /**
     * @param  Collection<int, Meeting>  $meetings
     */
    private function addAbilities(Collection $meetings): void
    {
        $user = auth('api')->user();
        $meetings->each(function (Meeting $meeting) use ($user) {
            $manage = $meeting->isManageableBy($user);
            $meeting->abilities = [
                'manage' => $manage,
                'respond' => (bool) $user->employee_id && $meeting->relationLoaded('participants')
                    && $meeting->participants->contains('employee_id', $user->employee_id),
                'convert' => $manage && $user->check('task.create'),
                'confirm' => $manage && $meeting->isRequested() && $user->check('meeting.edit'),
            ];
        });
    }

    /**
     * @return array<int, string>
     */
    private function listRelations(): array
    {
        return [
            'organizer:id,name,code,image',
            'chair:id,name,code,image',
            'project:id,code,name',
            'participants.employee:id,name,code,image',
            'createdBy:id,name,image,email',
        ];
    }

    private function trackedChanges(Meeting $meeting): array
    {
        $changes = [];
        foreach (self::TRACKED_FIELDS as $field) {
            if ($meeting->isDirty($field)) {
                $changes[$field] = [
                    'from' => $this->describeValue($field, $meeting->getOriginal($field)),
                    'to' => $this->describeValue($field, $meeting->getAttribute($field)),
                ];
            }
        }

        return $changes;
    }

    private function describeValue(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->toIso8601String();
        }
        if (in_array($field, ['organizer_id', 'chair_id'], true) && $value !== null) {
            return ['id' => (int) $value, 'name' => Employee::withoutGlobalScopes()->whereKey($value)->value('name')];
        }
        if ($field === 'project_id' && $value !== null) {
            return ['id' => (int) $value, 'name' => Project::whereKey($value)->value('name')];
        }

        return $value;
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<int, array{id: int, name: string|null}>
     */
    private function describeEmployees(array $employeeIds): array
    {
        if (! $employeeIds) {
            return [];
        }
        $names = Employee::withoutGlobalScopes()->whereIn('id', $employeeIds)->pluck('name', 'id');

        return array_values(array_map(fn (int $id) => ['id' => $id, 'name' => $names[$id] ?? null], $employeeIds));
    }

    public function record(Meeting $meeting, string $event, ?array $changes = null, ?string $reason = null): void
    {
        MeetingActivity::create([
            'meeting_id' => $meeting->id,
            'user_id' => auth('api')->id(),
            'event' => $event,
            'changes' => $changes,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    /**
     * Mail the users behind these employees, except whoever made the change.
     *
     * @param  array<int, int>  $employeeIds
     */
    public function notify(Meeting $meeting, array $employeeIds, string $kind, ?string $note = null, bool $isSeries = false, ?int $actorEmployeeId = null): void
    {
        $actorEmployeeId ??= auth('api')->user()?->employee_id;
        $recipients = User::whereIn('employee_id', array_diff($employeeIds, [$actorEmployeeId]))
            ->where('is_active', true)
            ->get();

        if ($recipients->isNotEmpty()) {
            DB::afterCommit(fn () => Notification::send($recipients, new MeetingNotification($meeting, $kind, $note, $isSeries)));
        }
    }
}
