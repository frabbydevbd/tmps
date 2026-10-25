<?php

namespace App\Services\Report;

use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Milestones against their target dates: finished on time or late, still
 * overdue, and how far targets moved from the first plan.
 */
final class MilestoneDelayReport
{
    /**
     * Each state's order in the list (most urgent first) and its label.
     */
    private const STATES = [
        'overdue' => ['rank' => 0, 'label' => 'Overdue'],
        'late' => ['rank' => 1, 'label' => 'Completed late'],
        'upcoming' => ['rank' => 2, 'label' => 'On track'],
        'on_time' => ['rank' => 3, 'label' => 'Completed on time'],
    ];

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function build(array $filters, array $period): array
    {
        $today = CarbonImmutable::today();
        $from = "{$period['from']} 00:00:00";
        $to = "{$period['to']} 23:59:59";

        $milestones = ProjectMilestone::query()
            ->whereIn('project_milestones.project_id', Project::query()->accessible()->select('projects.id'))
            ->whereNotNull('project_milestones.due_date')
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('project_milestones.project_id', $filters['project_id']))
            ->where(fn (Builder $q) => $q
                ->whereBetween('project_milestones.due_date', [$period['from'], $period['to']])
                ->orWhereBetween('project_milestones.completed_at', [$from, $to])
                ->orWhere(fn (Builder $open) => $open->whereNull('project_milestones.completed_at')->where('project_milestones.due_date', '<', $today->toDateString())))
            ->with('project:id,code,name')
            ->withCount([
                'tasks' => fn (Builder $q) => $q->withoutGlobalScopes(),
                'tasks as open_tasks_count' => fn (Builder $q) => $q->withoutGlobalScopes()->open(),
            ])
            ->get();

        $rows = $milestones->map(fn (ProjectMilestone $milestone) => $this->row($milestone, $today))
            ->sortBy([['state_rank', 'asc'], ['days_late', 'desc']])
            ->values();

        return [
            'filters' => $period,
            'totals' => $this->totals($rows),
            'rows' => $rows->all(),
            'definitions' => [
                'Scope: milestones with a target date in projects you can see, that are due in the period, were completed in the period, or are still open past their target today.',
                'On time = completed on or before the current target date; late = completed after it. Overdue = open and past the target date today.',
                'Days late = completion date (or today, when still open) − target date.',
                'Slip = current target − first target. The first target is recorded when the milestone gets a date; milestones created before this report started count their date at that time as the first one.',
                'On time % = completed on time ÷ completed.',
            ],
        ];
    }

    /**
     * @return array<int, array<int, string|int|null>>
     */
    public function csv(array $data): array
    {
        return [
            ['Project', 'Milestone', 'First target', 'Current target', 'Slip (days)', 'Times moved', 'Status', 'Completed', 'Days late', 'Open tasks', 'Tasks'],
            ...array_map(fn ($row) => [
                $row['project'], $row['label'], $row['original_due_date'], $row['due_date'], $row['slip_days'], $row['reschedule_count'],
                $row['state_label'], $row['completed_on'], $row['days_late'], $row['open_tasks'], $row['tasks'],
            ], $data['rows']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ProjectMilestone $milestone, CarbonImmutable $today): array
    {
        $due = CarbonImmutable::parse($milestone->due_date);
        $completed = $milestone->completed_at ? CarbonImmutable::parse($milestone->completed_at)->startOfDay() : null;
        $state = match (true) {
            $completed !== null => $completed->gt($due) ? 'late' : 'on_time',
            $due->lt($today) => 'overdue',
            default => 'upcoming',
        };
        $original = $milestone->original_due_date ? CarbonImmutable::parse($milestone->original_due_date) : null;

        return [
            'key' => $milestone->id,
            'label' => $milestone->name,
            'project' => $milestone->project ? "{$milestone->project->code} · {$milestone->project->name}" : null,
            'project_id' => $milestone->project_id,
            'original_due_date' => $original?->toDateString(),
            'due_date' => $due->toDateString(),
            'slip_days' => $original ? max(0, (int) $original->diffInDays($due, false)) : 0,
            'reschedule_count' => (int) $milestone->reschedule_count,
            'state' => $state,
            'state_label' => self::STATES[$state]['label'],
            'state_rank' => self::STATES[$state]['rank'],
            'completed_on' => $completed?->toDateString(),
            'days_late' => match ($state) {
                'late' => (int) $due->diffInDays($completed),
                'overdue' => (int) $due->diffInDays($today),
                default => 0,
            },
            'tasks' => (int) $milestone->tasks_count,
            'open_tasks' => (int) $milestone->open_tasks_count,
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    private function totals(Collection $rows): array
    {
        $completed = $rows->whereIn('state', ['on_time', 'late']);
        $delayed = $rows->whereIn('state', ['late', 'overdue']);
        $slipped = $rows->where('slip_days', '>', 0);

        return [
            'milestones' => $rows->count(),
            'completed' => $completed->count(),
            'on_time' => $rows->where('state', 'on_time')->count(),
            'late' => $rows->where('state', 'late')->count(),
            'overdue' => $rows->where('state', 'overdue')->count(),
            'upcoming' => $rows->where('state', 'upcoming')->count(),
            'on_time_percent' => $completed->count() ? (int) round($rows->where('state', 'on_time')->count() * 100 / $completed->count()) : null,
            'average_days_late' => $delayed->count() ? round($delayed->avg('days_late'), 1) : null,
            'max_days_late' => $delayed->max('days_late'),
            'slipped' => $slipped->count(),
            'average_slip_days' => $slipped->count() ? round($slipped->avg('slip_days'), 1) : null,
        ];
    }
}
