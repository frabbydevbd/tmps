<?php

namespace App\Services\Report;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Operational reports. Every figure is computed from records the viewer may
 * see, before it is added up, and each report states its formulas, scope
 * and date basis so the numbers can be checked against the source.
 */
final class ReportService
{
    public const REPORTS = ['time', 'tasks', 'estimates', 'recurring', 'meetings', 'milestones'];

    public function __construct(
        private readonly RecurringTaskReport $recurringReport,
        private readonly MeetingEffectivenessReport $meetingReport,
        private readonly MilestoneDelayReport $milestoneReport,
    ) {}

    /**
     * Time logged in the period, grouped.
     *
     * Scope: entries on tasks the viewer can open, by the viewer, by people
     * in departments or teams they supervise (with timesheet.approve), or by
     * anyone in their companies (with all.timesheet.access).
     *
     * @return array<string, mixed>
     */
    public function time(array $filters): array
    {
        $groupBy = in_array($filters['group_by'] ?? null, ['employee', 'project', 'task', 'day'], true) ? $filters['group_by'] : 'employee';
        $entries = $this->timeQuery($filters)
            ->with(['employee:id,name,code', 'project:id,code,name', 'task:id,code,title'])
            ->get(['time_entries.id', 'employee_id', 'task_id', 'project_id', 'work_date', 'minutes', 'is_billable']);

        $key = match ($groupBy) {
            'project' => fn (TimeEntry $entry) => $entry->project_id ?? 0,
            'task' => fn (TimeEntry $entry) => $entry->task_id,
            'day' => fn (TimeEntry $entry) => $entry->work_date->toDateString(),
            default => fn (TimeEntry $entry) => $entry->employee_id,
        };
        $label = match ($groupBy) {
            'project' => fn (TimeEntry $entry) => $entry->project ? "{$entry->project->code} · {$entry->project->name}" : 'No project',
            'task' => fn (TimeEntry $entry) => $entry->task ? "{$entry->task->code} · {$entry->task->title}" : 'Task',
            'day' => fn (TimeEntry $entry) => $entry->work_date->toDateString(),
            default => fn (TimeEntry $entry) => $entry->employee?->name ?? 'Former employee',
        };

        $rows = $entries->groupBy($key)->map(fn (Collection $group, $groupKey) => [
            'key' => $groupKey,
            'label' => $label($group->first()),
            'minutes' => (int) $group->sum('minutes'),
            'billable_minutes' => (int) $group->where('is_billable', true)->sum('minutes'),
            'entries' => $group->count(),
            'people' => $group->pluck('employee_id')->unique()->count(),
        ]);
        $rows = ($groupBy === 'day' ? $rows->sortKeys() : $rows->sortByDesc('minutes'))->values();

        $total = (int) $entries->sum('minutes');
        $billable = (int) $entries->where('is_billable', true)->sum('minutes');

        return [
            'filters' => [...$this->period($filters), 'group_by' => $groupBy],
            'totals' => [
                'minutes' => $total,
                'billable_minutes' => $billable,
                'non_billable_minutes' => $total - $billable,
                'billable_percent' => $total ? (int) round($billable * 100 / $total) : null,
                'entries' => $entries->count(),
                'people' => $entries->pluck('employee_id')->unique()->count(),
            ],
            'rows' => $rows->all(),
            'definitions' => [
                'Date basis: the work date of each entry, from and to inclusive.',
                'Scope: entries on tasks you can open, logged by you, by people in departments or teams you supervise (with timesheet approval), or by anyone in your companies (with access to all timesheets).',
                'Billable % = billable minutes ÷ all minutes in the period.',
                'People = distinct employees with at least one entry.',
            ],
        ];
    }

    /**
     * Task counts by status and over the period.
     *
     * @return array<string, mixed>
     */
    public function tasks(array $filters): array
    {
        $period = $this->period($filters);
        $base = fn () => Task::query()->accessible()->whereNull('tasks.archived_at')
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('tasks.project_id', $filters['project_id']))
            ->when(! empty($filters['company_id']), fn (Builder $q) => $q->where('tasks.company_id', $filters['company_id']));
        $closed = TaskStatus::whereIn('category', TaskStatus::CLOSED_CATEGORIES)->pluck('id');
        $done = TaskStatus::where('category', TaskStatus::CATEGORY_DONE)->pluck('id');
        $today = today()->toDateString();

        $byStatus = $base()->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')
            ->groupBy('task_statuses.id', 'task_statuses.name', 'task_statuses.category', 'task_statuses.color', 'task_statuses.display_order')
            ->orderBy('task_statuses.display_order')
            ->get(['task_statuses.id', 'task_statuses.name', 'task_statuses.category', 'task_statuses.color', DB::raw('COUNT(*) as total')])
            ->map(fn ($row) => ['status' => $row->name, 'category' => $row->category, 'color' => $row->color, 'count' => (int) $row->total]);

        $completed = $base()->whereIn('tasks.task_status_id', $done)
            ->whereBetween('tasks.completed_at', ["{$period['from']} 00:00:00", "{$period['to']} 23:59:59"]);
        $completedCount = (clone $completed)->count();
        $onTime = (clone $completed)->whereNotNull('tasks.due_date')->whereRaw('DATE(tasks.completed_at) <= tasks.due_date')->count();
        $withDue = (clone $completed)->whereNotNull('tasks.due_date')->count();

        $byProject = $base()->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->groupBy('tasks.project_id', 'projects.code', 'projects.name')
            ->get([
                'tasks.project_id',
                'projects.code',
                'projects.name',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN tasks.task_status_id IN ('.($closed->implode(',') ?: '0').') THEN 0 ELSE 1 END) as open_count'),
                DB::raw('SUM(CASE WHEN tasks.task_status_id IN ('.($closed->implode(',') ?: '0').") THEN 0 WHEN tasks.due_date < '{$today}' THEN 1 ELSE 0 END) as overdue_count"),
            ])
            ->map(fn ($row) => [
                'key' => $row->project_id ?? 0,
                'label' => $row->project_id ? "{$row->code} · {$row->name}" : 'No project',
                'total' => (int) $row->total,
                'open' => (int) $row->open_count,
                'overdue' => (int) $row->overdue_count,
            ])->sortByDesc('open')->values();

        return [
            'filters' => $period,
            'totals' => [
                'tasks' => (int) $byStatus->sum('count'),
                'open' => $base()->whereNotIn('tasks.task_status_id', $closed)->count(),
                'overdue' => $base()->whereNotIn('tasks.task_status_id', $closed)->whereDate('tasks.due_date', '<', $today)->count(),
                'blocked' => $base()->open()->whereHas('blockedBy', fn (Builder $q) => $q->withoutGlobalScopes()->open())->count(),
                'created' => $base()->whereBetween('tasks.created_at', ["{$period['from']} 00:00:00", "{$period['to']} 23:59:59"])->count(),
                'completed' => $completedCount,
                'on_time_percent' => $withDue ? (int) round($onTime * 100 / $withDue) : null,
            ],
            'by_status' => $byStatus->values()->all(),
            'rows' => $byProject->all(),
            'definitions' => [
                'Scope: tasks you can open; archived tasks are left out.',
                'Status counts and open, overdue and blocked are as of today; created and completed use the period (creation and completion time, inclusive).',
                'Overdue = open and due before today. Blocked = open and waiting on at least one open task.',
                'On time % = tasks completed in the period on or before their due date ÷ tasks completed in the period that had a due date.',
            ],
        ];
    }

    /**
     * Estimate against logged time for tasks with time or completion in the period.
     *
     * @return array<string, mixed>
     */
    public function estimates(array $filters): array
    {
        $period = $this->period($filters);
        $tasks = Task::query()->accessible()->whereNull('tasks.archived_at')
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('tasks.project_id', $filters['project_id']))
            ->where(fn (Builder $q) => $q
                ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('time_entries')->whereColumn('time_entries.task_id', 'tasks.id')
                    ->whereBetween('time_entries.work_date', [$period['from'], $period['to']]))
                ->orWhereBetween('tasks.completed_at', ["{$period['from']} 00:00:00", "{$period['to']} 23:59:59"]))
            ->with(['status:id,name,category', 'project:id,code,name'])
            ->withSum('timeEntries as logged_minutes', 'minutes')
            ->orderByDesc('tasks.id')
            ->limit(500)
            ->get(['tasks.id', 'tasks.code', 'tasks.title', 'tasks.estimate_minutes', 'tasks.task_status_id', 'tasks.project_id']);

        $rows = $tasks->map(function (Task $task) {
            $logged = (int) $task->logged_minutes;
            $estimate = $task->estimate_minutes;

            return [
                'key' => $task->id,
                'label' => "{$task->code} · {$task->title}",
                'project' => $task->project ? "{$task->project->code} · {$task->project->name}" : null,
                'status' => $task->status?->name,
                'estimate_minutes' => $estimate,
                'logged_minutes' => $logged,
                'variance_minutes' => $estimate ? $logged - $estimate : null,
                'variance_percent' => $estimate ? (int) round(($logged - $estimate) * 100 / $estimate) : null,
            ];
        })->sortByDesc(fn (array $row) => $row['variance_percent'] ?? PHP_INT_MIN)->values();

        $estimated = $rows->whereNotNull('estimate_minutes');

        return [
            'filters' => $period,
            'totals' => [
                'tasks' => $rows->count(),
                'estimated_tasks' => $estimated->count(),
                'estimate_minutes' => (int) $estimated->sum('estimate_minutes'),
                'logged_minutes' => (int) $estimated->sum('logged_minutes'),
                'over_estimate' => $estimated->filter(fn (array $row) => $row['variance_minutes'] > 0)->count(),
                'variance_percent' => $estimated->sum('estimate_minutes')
                    ? (int) round(($estimated->sum('logged_minutes') - $estimated->sum('estimate_minutes')) * 100 / $estimated->sum('estimate_minutes'))
                    : null,
            ],
            'rows' => $rows->all(),
            'definitions' => [
                'Scope: tasks you can open with time logged or completion in the period (at most 500).',
                'Logged = all time ever logged on the task by anyone, not only in the period.',
                'Variance = logged − estimate; variance % = variance ÷ estimate. Tasks without an estimate have no variance and are left out of the totals.',
            ],
        ];
    }

    /**
     * Completion and missed occurrences of repeating tasks, per series.
     *
     * @return array<string, mixed>
     */
    public function recurring(array $filters): array
    {
        return $this->recurringReport->build($filters, $this->period($filters));
    }

    /**
     * Meeting quality and follow-through, per series or one-off meeting.
     *
     * @return array<string, mixed>
     */
    public function meetings(array $filters): array
    {
        return $this->meetingReport->build($filters, $this->period($filters));
    }

    /**
     * Milestone delays against target dates and the first plan.
     *
     * @return array<string, mixed>
     */
    public function milestones(array $filters): array
    {
        return $this->milestoneReport->build($filters, $this->period($filters));
    }

    /**
     * Rows of a report as CSV lines, header first.
     *
     * @return array<int, array<int, string|int|null>>
     */
    public function csv(string $report, array $filters): array
    {
        $data = $this->{$report}($filters);

        return match ($report) {
            'recurring' => $this->recurringReport->csv($data),
            'meetings' => $this->meetingReport->csv($data),
            'milestones' => $this->milestoneReport->csv($data),
            'time' => [
                [ucfirst($data['filters']['group_by']), 'Hours', 'Billable hours', 'Entries', 'People'],
                ...array_map(fn ($row) => [$row['label'], round($row['minutes'] / 60, 2), round($row['billable_minutes'] / 60, 2), $row['entries'], $row['people']], $data['rows']),
            ],
            'tasks' => [
                ['Project', 'Tasks', 'Open', 'Overdue'],
                ...array_map(fn ($row) => [$row['label'], $row['total'], $row['open'], $row['overdue']], $data['rows']),
            ],
            default => [
                ['Task', 'Project', 'Status', 'Estimate hours', 'Logged hours', 'Variance hours', 'Variance %'],
                ...array_map(fn ($row) => [
                    $row['label'],
                    $row['project'],
                    $row['status'],
                    $row['estimate_minutes'] === null ? null : round($row['estimate_minutes'] / 60, 2),
                    round($row['logged_minutes'] / 60, 2),
                    $row['variance_minutes'] === null ? null : round($row['variance_minutes'] / 60, 2),
                    $row['variance_percent'],
                ], $data['rows']),
            ],
        };
    }

    /**
     * CSV text for spreadsheets: UTF-8 with a byte-order mark, and any cell
     * starting with = + - @ prefixed so it is not run as a formula.
     *
     * @param  array<int, array<int, string|int|float|null>>  $lines
     */
    public function toCsv(array $lines): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($out, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'{$value}" : $value, $line));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * @return Builder<TimeEntry>
     */
    private function timeQuery(array $filters): Builder
    {
        $period = $this->period($filters);
        $user = auth('api')->user();

        return TimeEntry::query()
            ->whereBetween('time_entries.work_date', [$period['from'], $period['to']])
            ->whereIn('time_entries.employee_id', $this->visibleEmployeeIds($user))
            ->whereIn('time_entries.task_id', Task::query()->accessible($user)->select('tasks.id'))
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('time_entries.project_id', $filters['project_id']))
            ->when(! empty($filters['employee_id']), fn (Builder $q) => $q->where('time_entries.employee_id', $filters['employee_id']))
            ->when(isset($filters['is_billable']) && $filters['is_billable'] !== '', fn (Builder $q) => $q->where('time_entries.is_billable', filter_var($filters['is_billable'], FILTER_VALIDATE_BOOLEAN)));
    }

    /**
     * Whose time the user may see in reports.
     *
     * @return array<int, int>
     */
    private function visibleEmployeeIds(User $user): array
    {
        $ids = $user->employee_id ? [$user->employee_id] : [];
        $query = Employee::withoutGlobalScopes();

        if ($user->check('all.timesheet.access')) {
            return $user->check('all.company.access')
                ? $query->pluck('id')->all()
                : array_values(array_unique([...$ids, ...$query->whereIn('company_id', getMyCompanyIds($user->id) ?: [0])->pluck('id')->all()]));
        }

        if ($user->employee_id && $user->check('timesheet.approve')) {
            $departments = getMyDepartmentIds($user->employee_id);
            $teams = getMyTeamIds($user->employee_id);
            if ($departments || $teams) {
                $ids = [...$ids, ...$query->where(fn ($q) => $q->whereIn('department_id', $departments ?: [0])->orWhereIn('team_id', $teams ?: [0]))->pluck('id')->all()];
            }
        }

        return array_values(array_unique($ids)) ?: [0];
    }

    /**
     * @return array{from: string, to: string}
     */
    private function period(array $filters): array
    {
        return [
            'from' => $filters['from'] ?? today()->startOfMonth()->toDateString(),
            'to' => $filters['to'] ?? today()->toDateString(),
        ];
    }
}
