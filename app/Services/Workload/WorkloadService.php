<?php

namespace App\Services\Workload;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\User;
use App\Models\Workload\EmployeeCapacity;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Compares the work assigned to people with how much they can work.
 *
 * Each open task's estimate is spread evenly over the assignee's working days
 * between its start and due date (a task with one date sits on that day).
 * Overdue open work is still owed, so it is placed on today. Tasks without
 * dates cannot be placed in time and are reported as undated backlog.
 * Capacity is the daily minutes of every working day in the window, using the
 * capacity record effective on that day or the organization default.
 */
final class WorkloadService
{
    public const SORTS = ['load', 'available', 'name'];

    public const STATUSES = ['over', 'busy', 'available', 'off'];

    /**
     * Employees whose workload the user may see: themselves, people in the
     * departments and teams they supervise, and with all.task.access everyone
     * inside their company/branch scope (the Employee global scopes).
     */
    public function visibleEmployees(?User $user = null): Builder
    {
        $user ??= auth('api')->user();
        $query = Employee::query();

        if ($user->check('all.task.access')) {
            return $query;
        }

        $employeeId = $user->employee_id;
        $departmentIds = $employeeId ? getMyDepartmentIds($employeeId) : [];
        $teamIds = $employeeId ? getMyTeamIds($employeeId) : [];

        return $query->where(fn (Builder $q) => $q->where('employees.id', $employeeId ?? 0)
            ->orWhereIn('employees.department_id', $departmentIds ?: [0])
            ->orWhereIn('employees.team_id', $teamIds ?: [0]));
    }

    public function assertVisible(int $employeeId): void
    {
        if (! $this->visibleEmployees()->whereKey($employeeId)->exists()) {
            throw new ApiException('You cannot see this person\'s workload.', 403);
        }
    }

    /**
     * The requested window, or the current week when none is given.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(array $data): array
    {
        if (empty($data['from'])) {
            $from = CarbonImmutable::today()->startOfWeek(((int) config('workload.week_starts_on')) % 7);

            return [$from, $from->addDays(6)];
        }

        $from = CarbonImmutable::parse($data['from'])->startOfDay();
        $to = empty($data['to']) ? $from->addDays(6) : CarbonImmutable::parse($data['to'])->startOfDay();

        if ($from->diffInDays($to) + 1 > (int) config('workload.max_window_days')) {
            throw ValidationException::withMessages([
                'to' => 'Workload can show at most '.config('workload.max_window_days').' days at a time.',
            ]);
        }

        return [$from, $to];
    }

    /**
     * Workload rows for the people the user may see, with team totals.
     *
     * @return array{rows: LengthAwarePaginator, totals: array<string, int>, window: array<string, mixed>}
     */
    public function getWorkload(array $data): array
    {
        [$from, $to] = $this->window($data);
        $limit = (int) config('workload.max_employees');

        $employees = $this->visibleEmployees()
            ->where('employees.is_active', true)
            ->with(['designation:id,name', 'department:id,name', 'team:id,name'])
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where(fn (Builder $sq) => $sq
                ->where('employees.name', 'like', '%'.$data['search_data'].'%')
                ->orWhere('employees.code', 'like', '%'.$data['search_data'].'%')))
            ->when(! empty($data['employee_id']), fn (Builder $q) => $q->whereIn('employees.id', (array) $data['employee_id']))
            ->tap(function (Builder $q) use ($data) {
                foreach (['company_id', 'branch_id', 'department_id', 'team_id'] as $column) {
                    if (! empty($data[$column])) {
                        $q->whereIn("employees.{$column}", (array) $data[$column]);
                    }
                }
            })
            ->orderBy('employees.name')
            ->limit($limit + 1)
            ->get(['id', 'name', 'code', 'image', 'company_id', 'branch_id', 'department_id', 'team_id', 'designation_id']);

        if ($employees->count() > $limit) {
            throw new ApiException("More than {$limit} people match. Filter by company, department or team.", 422);
        }

        $rows = $this->summarize($employees, $from, $to, true)->values();

        $totals = [
            'people' => $rows->count(),
            'capacity_minutes' => $rows->sum('capacity_minutes'),
            'assigned_minutes' => $rows->sum('assigned_minutes'),
            'over_count' => $rows->where('status', 'over')->count(),
            'busy_count' => $rows->where('status', 'busy')->count(),
            'available_minutes' => $rows->sum(fn (array $row) => max(0, $row['available_minutes'])),
            'unestimated_count' => $rows->sum('unestimated_count'),
            'overdue_count' => $rows->sum('overdue_count'),
            ...$this->unassignedWork($data, $from, $to),
        ];

        if (! empty($data['status'])) {
            $rows = $rows->whereIn('status', (array) $data['status'])->values();
        }

        $rows = match ($data['sort_by'] ?? 'load') {
            'name' => $rows,
            'available' => $rows->sortByDesc('available_minutes')->values(),
            default => $rows->sortByDesc(fn (array $row) => [$row['status'] === 'off' ? -1 : ($row['load_percent'] ?? PHP_INT_MAX), $row['assigned_minutes']])->values(),
        };

        $perPage = (int) ($data['paginate'] ?? config('app.paginate')) ?: 15;
        $page = max(1, (int) ($data['page'] ?? 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        return [
            'rows' => $paginator,
            'totals' => $totals,
            'window' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'busy_percent' => (int) config('workload.busy_percent'),
            ],
        ];
    }

    /**
     * Load figures for each employee in the window, keyed by employee ID. The
     * detailed form adds the per-day and per-project breakdown.
     *
     * Totals use all of the employee's open tasks so capacity is never
     * understated; project names are shown only for projects the user can
     * see, and other projects are grouped together.
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, array<string, mixed>>
     */
    public function summarize(Collection $employees, CarbonImmutable $from, CarbonImmutable $to, bool $detailed = false): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        $ids = $employees->pluck('id')->all();
        $today = CarbonImmutable::today();

        $records = EmployeeCapacity::whereIn('employee_id', $ids)
            ->orderBy('effective_from')
            ->get()
            ->groupBy('employee_id');

        $tasks = Task::query()
            ->open()
            ->whereIn('tasks.assignee_id', $ids)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $dated) => $dated
                    ->whereRaw('DATE(COALESCE(tasks.start_date, tasks.due_date)) <= ?', [$to->toDateString()])
                    ->whereRaw('DATE(COALESCE(tasks.due_date, tasks.start_date)) >= ?', [$from->toDateString()]))
                ->orWhereRaw('DATE(COALESCE(tasks.due_date, tasks.start_date)) < ?', [$today->toDateString()])
                ->orWhere(fn (Builder $undated) => $undated->whereNull('tasks.start_date')->whereNull('tasks.due_date')))
            ->get(['tasks.id', 'tasks.assignee_id', 'tasks.project_id', 'tasks.estimate_minutes', 'tasks.start_date', 'tasks.due_date'])
            ->groupBy('assignee_id');

        $projects = $detailed ? $this->visibleProjects($tasks->flatten()->pluck('project_id')->filter()->unique()->all()) : collect();

        return $employees->mapWithKeys(fn (Employee $employee) => [
            $employee->id => $this->summarizeEmployee(
                $employee,
                $records->get($employee->id, collect()),
                $tasks->get($employee->id, collect()),
                $projects,
                $from,
                $to,
                $today,
                $detailed,
            ),
        ]);
    }

    /**
     * One person's capacity and planned minutes per day, counted the same way
     * as the workload view. The given task is left out, so it can be planned
     * into the free time that remains.
     *
     * @return array<string, array{date: string, working: bool, capacity_minutes: int, assigned_minutes: float}>
     */
    public function dailyLoad(int $employeeId, CarbonImmutable $from, CarbonImmutable $to, ?int $exceptTaskId = null): array
    {
        $records = EmployeeCapacity::where('employee_id', $employeeId)->orderBy('effective_from')->get();
        $scheduleOn = fn (CarbonInterface $date) => $this->capacityOn($records, $date, $employeeId);
        $today = CarbonImmutable::today();

        $days = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $schedule = $scheduleOn($date);
            $working = $schedule->daily_minutes > 0 && $schedule->isWorkingDay($date);
            $days[$date->toDateString()] = [
                'date' => $date->toDateString(),
                'working' => $working,
                'capacity_minutes' => $working ? $schedule->daily_minutes : 0,
                'assigned_minutes' => 0.0,
            ];
        }

        Task::query()->open()->where('tasks.assignee_id', $employeeId)
            ->when($exceptTaskId, fn (Builder $q) => $q->where('tasks.id', '!=', $exceptTaskId))
            ->whereNotNull('tasks.estimate_minutes')
            ->where(fn (Builder $q) => $q->whereNotNull('tasks.start_date')->orWhereNotNull('tasks.due_date'))
            ->get(['tasks.id', 'tasks.estimate_minutes', 'tasks.start_date', 'tasks.due_date'])
            ->each(function (Task $task) use (&$days, $scheduleOn, $today) {
                foreach ($this->allocate($task, $scheduleOn, $today) as $date => $minutes) {
                    if (isset($days[$date])) {
                        $days[$date]['assigned_minutes'] += $minutes;
                    }
                }
            });

        return $days;
    }

    /**
     * The schedule that applies to a person on a date.
     */
    public function scheduleOn(int $employeeId, CarbonInterface $date): EmployeeCapacity
    {
        return $this->capacityOn(EmployeeCapacity::where('employee_id', $employeeId)->orderBy('effective_from')->get(), $date, $employeeId);
    }

    /**
     * The capacity that applies on a date: the latest record effective on or
     * before it, otherwise the organization default.
     *
     * @param  Collection<int, EmployeeCapacity>  $records  ordered by effective_from
     */
    public function capacityOn(Collection $records, CarbonInterface $date, int $employeeId): EmployeeCapacity
    {
        return $records->last(fn (EmployeeCapacity $record) => $record->effective_from->lte($date))
            ?? EmployeeCapacity::fallback($employeeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function describeSchedule(EmployeeCapacity $capacity): array
    {
        return [
            'daily_minutes' => $capacity->daily_minutes,
            'working_days' => array_values($capacity->working_days ?? []),
            'weekly_minutes' => $capacity->weeklyMinutes(),
            'effective_from' => $capacity->effective_from?->toDateString(),
            'is_default' => ! $capacity->exists,
        ];
    }

    /**
     * @param  Collection<int, EmployeeCapacity>  $records
     * @param  Collection<int, Task>  $tasks
     * @param  Collection<int, Project>  $projects
     * @return array<string, mixed>
     */
    private function summarizeEmployee(
        Employee $employee,
        Collection $records,
        Collection $tasks,
        Collection $projects,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $today,
        bool $detailed,
    ): array {
        $scheduleOn = fn (CarbonInterface $date) => $this->capacityOn($records, $date, $employee->id);

        $days = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $schedule = $scheduleOn($date);
            $working = $schedule->isWorkingDay($date);
            $days[$date->toDateString()] = [
                'date' => $date->toDateString(),
                'working' => $working,
                'capacity_minutes' => $working ? $schedule->daily_minutes : 0,
                'assigned_minutes' => 0.0,
            ];
        }

        $byProject = [];
        $taskCount = 0;
        $unestimated = 0;
        $overdue = 0;
        $undated = ['count' => 0, 'minutes' => 0];

        foreach ($tasks as $task) {
            if ($task->start_date === null && $task->due_date === null) {
                $undated['count']++;
                $undated['minutes'] += (int) $task->estimate_minutes;

                continue;
            }

            $end = $task->due_date ?? $task->start_date;
            $isOverdue = $end->lt($today);
            $overdue += $isOverdue ? 1 : 0;

            $allocation = $this->allocate($task, $scheduleOn, $today);
            $inWindow = array_intersect_key($allocation, $days);
            if (! $inWindow) {
                continue;
            }

            $taskCount++;
            if (! $task->estimate_minutes) {
                $unestimated++;

                continue;
            }

            foreach ($inWindow as $date => $minutes) {
                $days[$date]['assigned_minutes'] += $minutes;
            }

            $key = $this->projectKey($task->project_id, $projects);
            $byProject[$key] = ($byProject[$key] ?? 0) + array_sum($inWindow);
        }

        $capacity = (int) array_sum(array_column($days, 'capacity_minutes'));
        $assigned = (int) round(array_sum(array_column($days, 'assigned_minutes')));
        $loadPercent = $capacity > 0 ? (int) round($assigned * 100 / $capacity) : null;

        $row = [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'code' => $employee->code,
                'image' => $employee->image ? asset($employee->image) : null,
                'designation' => $employee->relationLoaded('designation') ? $employee->designation?->only(['id', 'name']) : null,
                'department' => $employee->relationLoaded('department') ? $employee->department?->only(['id', 'name']) : null,
                'team' => $employee->relationLoaded('team') ? $employee->team?->only(['id', 'name']) : null,
            ],
            'schedule' => $this->describeSchedule($scheduleOn($from)),
            'capacity_minutes' => $capacity,
            'assigned_minutes' => $assigned,
            'available_minutes' => $capacity - $assigned,
            'load_percent' => $loadPercent,
            'status' => $this->status($capacity, $assigned, $loadPercent),
            'task_count' => $taskCount,
            'unestimated_count' => $unestimated,
            'overdue_count' => $overdue,
            'undated' => $undated,
        ];

        if ($detailed) {
            arsort($byProject);
            $row['projects'] = collect($byProject)->map(fn (float $minutes, string $key) => [
                ...$this->describeProjectKey($key, $projects),
                'minutes' => (int) round($minutes),
            ])->values()->all();
            $row['days'] = array_values(array_map(fn (array $day) => [
                ...$day,
                'assigned_minutes' => (int) round($day['assigned_minutes']),
            ], $days));
        }

        return $row;
    }

    /**
     * Minutes of the task's estimate per date, spread over the assignee's
     * working days between start and due date. Overdue work is placed on
     * today. When the span has no working day the estimate sits on its last day.
     *
     * @return array<string, float>
     */
    private function allocate(Task $task, \Closure $scheduleOn, CarbonImmutable $today): array
    {
        $start = CarbonImmutable::parse($task->start_date ?? $task->due_date);
        $end = CarbonImmutable::parse($task->due_date ?? $task->start_date);

        if ($end->lt($today)) {
            $start = $end = $today;
        }
        if ($start->gt($end)) {
            $start = $end;
        }

        $dates = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $schedule = $scheduleOn($date);
            if ($schedule->daily_minutes > 0 && $schedule->isWorkingDay($date)) {
                $dates[] = $date->toDateString();
            }
        }
        $dates = $dates ?: [$end->toDateString()];
        $share = ((int) $task->estimate_minutes) / count($dates);

        return array_fill_keys($dates, $share);
    }

    private function status(int $capacity, int $assigned, ?int $loadPercent): string
    {
        if ($capacity === 0) {
            return $assigned > 0 ? 'over' : 'off';
        }
        if ($assigned > $capacity) {
            return 'over';
        }

        return $loadPercent >= (int) config('workload.busy_percent') ? 'busy' : 'available';
    }

    /**
     * Open work in the window that nobody owns yet, among tasks the user can see.
     *
     * @return array{unassigned_count: int, unassigned_minutes: int}
     */
    private function unassignedWork(array $data, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $filters = array_intersect_key($data, array_flip(['company_id', 'branch_id', 'department_id', 'team_id']));

        $row = Task::query()
            ->accessible()
            ->open()
            ->dataFilter($filters)
            ->whereNull('tasks.assignee_id')
            ->whereRaw('DATE(COALESCE(tasks.start_date, tasks.due_date)) <= ?', [$to->toDateString()])
            ->whereRaw('DATE(COALESCE(tasks.due_date, tasks.start_date)) >= ?', [$from->toDateString()])
            ->toBase()
            ->selectRaw('count(*) as total, coalesce(sum(tasks.estimate_minutes), 0) as minutes')
            ->first();

        return ['unassigned_count' => (int) $row->total, 'unassigned_minutes' => (int) $row->minutes];
    }

    /**
     * @param  array<int, int>  $projectIds
     * @return Collection<int, Project>
     */
    private function visibleProjects(array $projectIds): Collection
    {
        if (! $projectIds) {
            return collect();
        }

        return Project::query()->accessible()->whereIn('projects.id', $projectIds)
            ->get(['projects.id', 'projects.code', 'projects.name'])
            ->keyBy('id');
    }

    private function projectKey(?int $projectId, Collection $projects): string
    {
        if ($projectId === null) {
            return 'none';
        }

        return $projects->has($projectId) ? (string) $projectId : 'restricted';
    }

    /**
     * @return array{id: int|null, code: string|null, name: string|null, kind: string}
     */
    private function describeProjectKey(string $key, Collection $projects): array
    {
        if ($key === 'none' || $key === 'restricted') {
            return ['id' => null, 'code' => null, 'name' => null, 'kind' => $key];
        }

        $project = $projects->get((int) $key);

        return ['id' => $project->id, 'code' => $project->code, 'name' => $project->name, 'kind' => 'project'];
    }
}
