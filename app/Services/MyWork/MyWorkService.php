<?php

namespace App\Services\MyWork;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskActivity;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use App\Models\Workload\EmployeeCapacity;
use App\Services\Meeting\MeetingService;
use App\Services\Project\ProjectService;
use App\Services\Workload\WorkloadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in person's own work in one place: tasks grouped by due date,
 * project or status; their projects as goals; the weekly timesheet; their
 * meeting record; and a day-by-day history of what they completed, logged,
 * attended and changed.
 */
final class MyWorkService
{
    public const INVOLVEMENTS = ['assigned', 'reviewing', 'supporting', 'following', 'created'];

    public const GROUPINGS = ['due', 'project', 'status', 'priority'];

    /**
     * Most open tasks one task tab returns.
     */
    public const TASK_LIMIT = 300;

    /**
     * Most activity events the history returns.
     */
    public const ACTIVITY_LIMIT = 300;

    public const HISTORY_DAYS = 14;

    public function __construct(
        private WorkloadService $workload,
        private ProjectService $projects,
        private MeetingService $meetings,
    ) {}

    /**
     * Header counts, today's focus (including meetings, for people with
     * meeting access) and the person's goals.
     *
     * @return array<string, mixed>
     */
    public function getOverview(array $data = []): array
    {
        $user = auth('api')->user();
        $employee = $this->employeeOf($user);
        $today = CarbonImmutable::today();
        [$weekFrom, $weekTo] = $this->week(null);

        $counts = collect(self::INVOLVEMENTS)->mapWithKeys(fn (string $involvement) => [
            $involvement => $this->openTasks($user, $involvement)->count(),
        ])->all();

        $assigned = fn () => $this->openTasks($user, 'assigned');
        $workload = $this->workload->summarize(collect([$employee]), $today, $today, true)->first();

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'code' => $employee->code,
                'image' => $employee->image ? asset($employee->image) : null,
                'designation' => $employee->designation?->only(['id', 'name']),
            ],
            'counts' => [
                ...$counts,
                'overdue' => $assigned()->whereDate('tasks.due_date', '<', $today)->count(),
                'due_today' => $assigned()->whereDate('tasks.due_date', $today)->count(),
                'completed_this_week' => Task::query()
                    ->where('tasks.assignee_id', $employee->id)
                    ->whereNull('tasks.archived_at')
                    ->whereBetween('tasks.completed_at', [$weekFrom->startOfDay(), $weekTo->endOfDay()])
                    ->count(),
            ],
            'today' => [
                'date' => $today->toDateString(),
                'capacity_minutes' => $workload['capacity_minutes'] ?? 0,
                'planned_minutes' => $workload['assigned_minutes'] ?? 0,
                'logged_minutes' => $this->loggedMinutes($employee->id, $today, $today),
            ],
            'week' => [
                'from' => $weekFrom->toDateString(),
                'to' => $weekTo->toDateString(),
                'logged_minutes' => $this->loggedMinutes($employee->id, $weekFrom, $weekTo),
                'capacity_minutes' => $this->capacityMinutes($employee->id, $weekFrom, $weekTo),
            ],
            'meetings_today' => $user->check('meeting.access') ? $this->meetings->getMyDay($data['timezone'] ?? null) : null,
            'goals' => $this->goals($employee),
        ];
    }

    /**
     * Open tasks for one involvement, grouped for display.
     *
     * @return array<string, mixed>
     */
    public function getTasks(array $data): array
    {
        $user = auth('api')->user();
        $this->employeeOf($user);
        $involvement = $data['involvement'] ?? 'assigned';
        $groupBy = $data['group_by'] ?? 'due';

        $tasks = $this->openTasks($user, $involvement, $data['search_data'] ?? null)
            ->with(['status:id,name,color,category', 'project:id,code,name', 'parent:id,code,title'])
            ->orderByRaw('CASE WHEN tasks.due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('tasks.due_date')
            ->orderByDesc('tasks.priority')
            ->orderBy('tasks.id')
            ->limit(self::TASK_LIMIT + 1)
            ->get();

        $truncated = $tasks->count() > self::TASK_LIMIT;
        $tasks = $tasks->take(self::TASK_LIMIT);
        $logged = $this->loggedByTask($tasks->pluck('id')->all());
        $rows = $tasks->map(fn (Task $task) => $this->describeTask($task, $logged));

        return [
            'involvement' => $involvement,
            'group_by' => $groupBy,
            'total' => $rows->count(),
            'truncated' => $truncated,
            'groups' => $this->group($rows, $groupBy),
        ];
    }

    /**
     * One week of the person's time: what they logged each day against their
     * capacity and the work planned for them, split by billable and project.
     *
     * @return array<string, mixed>
     */
    public function getTimesheet(array $data): array
    {
        $user = auth('api')->user();
        $employee = $this->employeeOf($user);
        [$from, $to] = $this->week($data['from'] ?? null);

        $entries = TimeEntry::with(['task:id,code,title,estimate_minutes', 'project:id,code,name'])
            ->ownedBy($user)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('work_date')
            ->orderBy('id')
            ->get();

        $planned = collect($this->workload->summarize(collect([$employee]), $from, $to, true)->first()['days'] ?? [])
            ->keyBy('date');
        $byDate = $entries->groupBy(fn (TimeEntry $entry) => $entry->work_date->toDateString());

        $days = collect($planned)->map(function (array $day, string $date) use ($byDate) {
            $dayEntries = $byDate->get($date, collect());

            return [
                'date' => $date,
                'working' => $day['working'],
                'capacity_minutes' => $day['capacity_minutes'],
                'planned_minutes' => $day['assigned_minutes'],
                'logged_minutes' => (int) $dayEntries->sum('minutes'),
                'billable_minutes' => (int) $dayEntries->where('is_billable', true)->sum('minutes'),
                'entries' => $dayEntries->map(fn (TimeEntry $entry) => $this->describeEntry($entry))->values()->all(),
            ];
        })->values();

        $taskIds = $entries->pluck('task_id')->unique()->values()->all();
        $myTotals = TimeEntry::query()->ownedBy($user)->whereIn('task_id', $taskIds ?: [0])
            ->groupBy('task_id')->selectRaw('task_id, SUM(minutes) as minutes')->pluck('minutes', 'task_id');
        $allTotals = $this->loggedByTask($taskIds);

        $logged = (int) $entries->sum('minutes');
        $billable = (int) $entries->where('is_billable', true)->sum('minutes');

        return [
            'window' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => [
                'logged_minutes' => $logged,
                'billable_minutes' => $billable,
                'non_billable_minutes' => $logged - $billable,
                'capacity_minutes' => (int) $days->sum('capacity_minutes'),
                'planned_minutes' => (int) $days->sum('planned_minutes'),
                'entry_count' => $entries->count(),
            ],
            'days' => $days->all(),
            'projects' => $entries->groupBy(fn (TimeEntry $entry) => $entry->project_id ?? 0)
                ->map(fn (Collection $group, int $projectId) => [
                    'id' => $projectId ?: null,
                    'name' => $group->first()->project?->name ?? 'No project',
                    'minutes' => (int) $group->sum('minutes'),
                ])->sortByDesc('minutes')->values()->all(),
            'tasks' => $entries->groupBy('task_id')->map(fn (Collection $group, int $taskId) => [
                'task' => $group->first()->task?->only(['id', 'code', 'title']),
                'estimate_minutes' => $group->first()->task?->estimate_minutes,
                'week_minutes' => (int) $group->sum('minutes'),
                'my_minutes' => (int) ($myTotals[$taskId] ?? 0),
                'total_minutes' => (int) ($allTotals[$taskId] ?? 0),
            ])->sortByDesc('week_minutes')->values()->all(),
        ];
    }

    /**
     * What the person did, day by day: tasks they completed, time they logged,
     * meetings they took part in and the changes they made to tasks they can
     * still see.
     *
     * @return array<string, mixed>
     */
    public function getHistory(array $data): array
    {
        $user = auth('api')->user();
        $employee = $this->employeeOf($user);
        $to = empty($data['to']) ? CarbonImmutable::today() : CarbonImmutable::parse($data['to'])->startOfDay();
        $from = empty($data['from']) ? $to->subDays(self::HISTORY_DAYS - 1) : CarbonImmutable::parse($data['from'])->startOfDay();

        if ($from->gt($to)) {
            throw ValidationException::withMessages(['from' => 'The start date must be on or before the end date.']);
        }
        if ($from->diffInDays($to) + 1 > (int) config('workload.max_window_days')) {
            throw ValidationException::withMessages([
                'to' => 'History can show at most '.config('workload.max_window_days').' days at a time.',
            ]);
        }

        $completed = Task::query()
            ->with(['status:id,name,color,category', 'project:id,code,name'])
            ->where('tasks.assignee_id', $employee->id)
            ->whereNull('tasks.archived_at')
            ->whereBetween('tasks.completed_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderByDesc('tasks.completed_at')
            ->get();

        $logged = TimeEntry::query()->ownedBy($user)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('work_date')
            ->selectRaw('work_date, SUM(minutes) as minutes, COUNT(*) as entries')
            ->get()
            ->mapWithKeys(fn ($row) => [CarbonImmutable::parse($row->getRawOriginal('work_date'))->toDateString() => [
                'minutes' => (int) $row->minutes,
                'entries' => (int) $row->entries,
            ]]);

        $activities = TaskActivity::query()
            ->with('task:id,code,title')
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->whereIn('task_id', Task::query()->accessible($user)->select('tasks.id'))
            ->orderByDesc('id')
            ->limit(self::ACTIVITY_LIMIT + 1)
            ->get();
        $activitiesTruncated = $activities->count() > self::ACTIVITY_LIMIT;
        $activities = $activities->take(self::ACTIVITY_LIMIT);

        $meetingsByDate = $user->check('meeting.access')
            ? $this->meetings->getMyPastMeetingsByDate($from, $to, $data['timezone'] ?? null)
            : collect();

        $completedByDate = $completed->groupBy(fn (Task $task) => $task->completed_at->toDateString());
        $activitiesByDate = $activities->groupBy(fn (TaskActivity $activity) => $activity->created_at->toDateString());

        $days = [];
        for ($date = $to; $date->gte($from); $date = $date->subDay()) {
            $key = $date->toDateString();
            $dayCompleted = $completedByDate->get($key, collect());
            $dayActivities = $activitiesByDate->get($key, collect());
            $dayLogged = $logged->get($key, ['minutes' => 0, 'entries' => 0]);
            $dayMeetings = $meetingsByDate->get($key, collect());

            if ($dayCompleted->isEmpty() && $dayActivities->isEmpty() && $dayMeetings->isEmpty() && ! $dayLogged['minutes']) {
                continue;
            }

            $days[] = [
                'date' => $key,
                'logged_minutes' => $dayLogged['minutes'],
                'entry_count' => $dayLogged['entries'],
                'completed' => $dayCompleted->map(fn (Task $task) => [
                    ...$task->only(['id', 'code', 'title', 'priority']),
                    'project' => $task->project?->only(['id', 'code', 'name']),
                    'due_date' => $task->due_date?->toDateString(),
                    'completed_at' => $task->completed_at,
                    'on_time' => $this->isOnTime($task),
                ])->values()->all(),
                'activities' => $dayActivities->map(fn (TaskActivity $activity) => [
                    'id' => $activity->id,
                    'event' => $activity->event,
                    'changes' => $activity->changes,
                    'created_at' => $activity->created_at,
                    'task' => $activity->task?->only(['id', 'code', 'title']),
                ])->values()->all(),
                'meetings' => $dayMeetings->map(fn (array $meeting) => array_diff_key($meeting, ['local_date' => true]))->values()->all(),
            ];
        }

        $onTime = $completed->filter(fn (Task $task) => $this->isOnTime($task))->count();

        return [
            'window' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => [
                'completed' => $completed->count(),
                'on_time' => $onTime,
                'on_time_percent' => $completed->count() ? (int) round($onTime * 100 / $completed->count()) : null,
                'logged_minutes' => (int) $logged->sum('minutes'),
                'active_days' => count($days),
                'activity_count' => $activities->count(),
                'meetings' => $meetingsByDate->flatten(1)->count(),
                'meeting_minutes' => (int) $meetingsByDate->flatten(1)->sum('duration_minutes'),
            ],
            'activities_truncated' => $activitiesTruncated,
            'days' => $days,
        ];
    }

    private function isOnTime(Task $task): bool
    {
        return $task->due_date === null
            || $task->completed_at->toDateString() <= $task->due_date->toDateString();
    }

    private function employeeOf(User $user): Employee
    {
        $employee = $user->employee_id
            ? Employee::withoutGlobalScopes()->with('designation:id,name')->find($user->employee_id)
            : null;

        if (! $employee) {
            throw new ApiException('Your account is not linked to an employee, so there is no personal work to show.', 403);
        }

        return $employee;
    }

    /**
     * Open (not done, cancelled or archived) tasks the user is involved in.
     */
    private function openTasks(User $user, string $involvement, ?string $search = null): Builder
    {
        return Task::query()
            ->accessible($user)
            ->dataFilter(['involvement' => $involvement, 'search_data' => $search])
            ->open();
    }

    /**
     * The person's projects as goals: projects they manage or belong to that
     * are not closed or archived, with the task figures the portal derives
     * project health from.
     *
     * @return array<int, array<string, mixed>>
     */
    private function goals(Employee $employee): array
    {
        $projects = Project::query()
            ->whereNull('projects.archived_at')
            ->whereNotIn('projects.status', Project::CLOSED_STATUSES)
            ->where(fn (Builder $q) => $q->where('projects.manager_id', $employee->id)
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->where('project_members.employee_id', $employee->id)))
            ->orderByRaw('CASE WHEN projects.planned_end_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('projects.planned_end_date')
            ->limit(20)
            ->get(['id', 'code', 'name', 'status', 'manager_id', 'planned_end_date']);

        $stats = $this->projects->taskStats($projects->pluck('id')->all(), true);
        $myOpen = Task::query()->open()
            ->where('tasks.assignee_id', $employee->id)
            ->whereIn('tasks.project_id', $projects->pluck('id')->all() ?: [0])
            ->groupBy('tasks.project_id')
            ->selectRaw('tasks.project_id, COUNT(*) as open_count')
            ->pluck('open_count', 'project_id');

        return $projects->map(fn (Project $project) => [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'status' => ['value' => $project->status, 'label' => Project::STATUSES[$project->status] ?? $project->status],
            'role' => $project->manager_id === $employee->id ? 'manager' : 'member',
            'planned_end_date' => $project->planned_end_date?->toDateString(),
            'archived_at' => null,
            'task_stats' => $stats[$project->id],
            'my_open_tasks' => (int) ($myOpen[$project->id] ?? 0),
        ])->all();
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return Collection<int, int>
     */
    private function loggedByTask(array $taskIds): Collection
    {
        if (! $taskIds) {
            return collect();
        }

        return TimeEntry::query()->whereIn('task_id', $taskIds)
            ->groupBy('task_id')
            ->selectRaw('task_id, SUM(minutes) as minutes')
            ->pluck('minutes', 'task_id');
    }

    private function loggedMinutes(int $employeeId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) TimeEntry::query()->where('employee_id', $employeeId)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->sum('minutes');
    }

    private function capacityMinutes(int $employeeId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $records = EmployeeCapacity::where('employee_id', $employeeId)->orderBy('effective_from')->get();
        $minutes = 0;
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $schedule = $this->workload->capacityOn($records, $date, $employeeId);
            $minutes += $schedule->isWorkingDay($date) ? $schedule->daily_minutes : 0;
        }

        return $minutes;
    }

    /**
     * The week containing the given date, starting on the organization's
     * first weekday; the current week when no date is given.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function week(?string $date): array
    {
        $from = ($date ? CarbonImmutable::parse($date) : CarbonImmutable::today())
            ->startOfDay()
            ->startOfWeek(((int) config('workload.week_starts_on')) % 7);

        return [$from, $from->addDays(6)];
    }

    /**
     * @param  Collection<int, int>  $logged
     * @return array<string, mixed>
     */
    private function describeTask(Task $task, Collection $logged): array
    {
        return [
            'id' => $task->id,
            'code' => $task->code,
            'title' => $task->title,
            'priority' => $task->priority,
            'status' => $task->status?->only(['id', 'name', 'color', 'category']),
            'project' => $task->project?->only(['id', 'code', 'name']),
            'parent' => $task->parent?->only(['id', 'code', 'title']),
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'estimate_minutes' => $task->estimate_minutes,
            'logged_minutes' => (int) ($logged[$task->id] ?? 0),
            'is_overdue' => $task->isOverdue(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeEntry(TimeEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'task_id' => $entry->task_id,
            'task' => $entry->task?->only(['id', 'code', 'title']),
            'project' => $entry->project?->only(['id', 'code', 'name']),
            'work_date' => $entry->work_date->toDateString(),
            'minutes' => $entry->minutes,
            'is_billable' => $entry->is_billable,
            'description' => $entry->description,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function group(Collection $rows, string $groupBy): array
    {
        $today = CarbonImmutable::today();
        [, $weekEnd] = $this->week(null);

        [$keyOf, $order] = match ($groupBy) {
            'project' => [
                fn (array $row) => $row['project'] ? 'project:'.$row['project']['id'] : 'project:none',
                null,
            ],
            'status' => [
                fn (array $row) => 'status:'.($row['status']['id'] ?? 0),
                null,
            ],
            'priority' => [
                fn (array $row) => 'priority:'.$row['priority'],
                array_map(fn (int $priority) => "priority:{$priority}", array_reverse(array_keys(Task::PRIORITIES))),
            ],
            default => [
                function (array $row) use ($today, $weekEnd) {
                    if (! $row['due_date']) {
                        return 'due:none';
                    }
                    $due = CarbonImmutable::parse($row['due_date']);

                    return match (true) {
                        $due->lt($today) => 'due:overdue',
                        $due->eq($today) => 'due:today',
                        $due->lte($weekEnd) => 'due:week',
                        default => 'due:later',
                    };
                },
                ['due:overdue', 'due:today', 'due:week', 'due:later', 'due:none'],
            ],
        };

        $groups = $rows->groupBy($keyOf);
        $keys = $order
            ? collect($order)->filter(fn (string $key) => $groups->has($key))->values()
            : $groups->keys();

        return $keys->map(function (string $key) use ($groups) {
            $items = $groups->get($key);
            $first = $items->first();

            return [
                'key' => $key,
                ...$this->describeGroup($key, $first),
                'count' => $items->count(),
                'estimate_minutes' => (int) $items->sum('estimate_minutes'),
                'logged_minutes' => (int) $items->sum('logged_minutes'),
                'tasks' => $items->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $sample  a task in the group
     * @return array{label: string, color: string|null}
     */
    private function describeGroup(string $key, array $sample): array
    {
        return match (true) {
            $key === 'due:overdue' => ['label' => 'Overdue', 'color' => 'error'],
            $key === 'due:today' => ['label' => 'Today', 'color' => 'warning'],
            $key === 'due:week' => ['label' => 'This week', 'color' => 'primary'],
            $key === 'due:later' => ['label' => 'Later', 'color' => 'info'],
            $key === 'due:none' => ['label' => 'No due date', 'color' => 'secondary'],
            $key === 'project:none' => ['label' => 'No project', 'color' => 'secondary'],
            str_starts_with($key, 'project:') => ['label' => $sample['project']['name'], 'color' => 'primary'],
            str_starts_with($key, 'status:') => ['label' => $sample['status']['name'] ?? 'No status', 'color' => $sample['status']['color'] ?? null],
            default => [
                'label' => Task::PRIORITIES[$sample['priority']] ?? 'No priority',
                'color' => [4 => 'error', 3 => 'warning', 2 => 'info', 1 => 'secondary'][$sample['priority']] ?? 'secondary',
            ],
        };
    }
}
