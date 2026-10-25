<?php

namespace App\Services\Project;

use App\Models\Project\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every project the user can see, side by side. Health is worked out for
 * the whole filtered set (a few grouped queries), so it can be filtered,
 * sorted and summed; the set is capped at projects.portfolio_limit.
 */
final class ProjectPortfolioService
{
    private const HEALTH_RANK = ['off_track' => 0, 'at_risk' => 1, 'on_track' => 2, 'none' => 3];

    private const SORTS = ['name', 'planned_end_date', 'health', 'progress'];

    public function __construct(protected ProjectService $projectService) {}

    /**
     * @return array{projects: LengthAwarePaginator, summary: array<string, mixed>, truncated: bool}
     */
    public function getPortfolio(array $data): array
    {
        $limit = config('projects.portfolio_limit');
        $projects = Project::with(['company:id,name', 'department:id,name', 'manager:id,name,code,image'])
            ->accessible()
            ->dataFilter($data)
            ->when(! empty($data['end_from']), fn (Builder $q) => $q->whereDate('projects.planned_end_date', '>=', $data['end_from']))
            ->when(! empty($data['end_to']), fn (Builder $q) => $q->whereDate('projects.planned_end_date', '<=', $data['end_to']))
            ->orderBy('projects.id')
            ->limit($limit + 1)
            ->get();

        $truncated = $projects->count() > $limit;
        $projects = $projects->take($limit)->values();
        $this->projectService->addFigures($projects);
        $this->addNextMilestones($projects);

        $health = (array) ($data['health'] ?? []);
        if ($health) {
            $projects = $projects->filter(fn (Project $project) => in_array($project->health['level'] ?? 'none', $health, true))->values();
        }

        $sorted = $this->sort($projects, $data['sort_by'] ?? 'health', ($data['sort_direction'] ?? 'asc') === 'desc');
        $perPage = (int) ($data['paginate'] ?? config('app.paginate') ?? 25);
        $page = max(1, (int) ($data['page'] ?? 1));

        return [
            'projects' => new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page, [
                'path' => request()->url(),
                'query' => request()->query(),
            ]),
            'summary' => $this->summary($sorted),
            'truncated' => $truncated,
        ];
    }

    /**
     * Totals over the filtered projects. Money appears only for viewers who may see it.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<string, mixed>
     */
    private function summary(Collection $projects): array
    {
        $open = $projects->filter(fn (Project $project) => ! $project->isClosed() && ! $project->isArchived());
        $budgeted = $projects->filter(fn (Project $project) => $project->budgetSummary !== null && $project->budgetSummary['amount'] !== null);

        return [
            'projects' => $projects->count(),
            'by_status' => collect(Project::STATUSES)->map(fn ($label, $status) => [
                'value' => $status,
                'label' => $label,
                'count' => $projects->where('status', $status)->count(),
            ])->values()->all(),
            'by_health' => collect(ProjectHealthService::LEVELS)->map(fn ($label, $level) => [
                'value' => $level,
                'label' => $label,
                'count' => $open->filter(fn (Project $project) => ($project->health['level'] ?? null) === $level)->count(),
            ])->values()->all(),
            'tasks' => [
                'open' => $projects->sum(fn (Project $project) => $project->taskStats['open'] ?? 0),
                'overdue' => $projects->sum(fn (Project $project) => $project->taskStats['overdue'] ?? 0),
                'blocked' => $projects->sum(fn (Project $project) => $project->taskStats['blocked'] ?? 0),
            ],
            'milestones' => [
                'total' => $projects->sum(fn (Project $project) => $project->milestoneStats['total'] ?? 0),
                'overdue' => $projects->sum(fn (Project $project) => $project->milestoneStats['overdue'] ?? 0),
            ],
            // Per currency, so different currencies are never added together.
            'budget' => auth('api')->user()->check('project-budget.access')
                ? $budgeted->groupBy(fn (Project $project) => $project->budgetSummary['currency'])
                    ->map(fn (Collection $group, string $currency) => [
                        'currency' => $currency,
                        'amount' => round($group->sum(fn (Project $project) => $project->budgetSummary['amount']), 2),
                        'spent' => round($group->sum(fn (Project $project) => $project->budgetSummary['spent']), 2),
                        'over_budget' => $group->filter(fn (Project $project) => $project->budgetSummary['spent'] > $project->budgetSummary['amount'])->count(),
                    ])->values()->all()
                : null,
        ];
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function sort(Collection $projects, string $sortBy, bool $descending): Collection
    {
        $sortBy = in_array($sortBy, self::SORTS, true) ? $sortBy : 'health';
        $key = match ($sortBy) {
            'name' => fn (Project $project) => mb_strtolower($project->name),
            'planned_end_date' => fn (Project $project) => $project->planned_end_date?->toDateString() ?? '9999-12-31',
            'progress' => fn (Project $project) => $project->taskStats['percent'] ?? -1,
            default => fn (Project $project) => sprintf('%d-%s', self::HEALTH_RANK[$project->health['level'] ?? 'none'], $project->planned_end_date?->toDateString() ?? '9999-12-31'),
        };

        return $projects->sortBy($key, SORT_REGULAR, $descending)->values();
    }

    /**
     * The earliest open milestone of each project.
     *
     * @param  Collection<int, Project>  $projects
     */
    private function addNextMilestones(Collection $projects): void
    {
        $ids = $projects->pluck('id')->all();
        $next = $ids ? DB::table('project_milestones')
            ->whereIn('project_id', $ids)
            ->whereNull('completed_at')
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['project_id', 'name', 'due_date'])
            ->unique('project_id')
            ->keyBy('project_id') : collect();

        $projects->each(fn (Project $project) => $project->nextMilestone = isset($next[$project->id]) ? [
            'name' => $next[$project->id]->name,
            'due_date' => substr($next[$project->id]->due_date, 0, 10),
            'is_overdue' => substr($next[$project->id]->due_date, 0, 10) < now()->toDateString(),
        ] : null);
    }
}
