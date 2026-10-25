<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Project\Project;
use App\Models\Project\ProjectCostEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A project's budget and the costs recorded against it. Seeing money needs
 * project-budget.access; changing it needs project-budget.edit and the right
 * to manage the project. This is a running total for planning, not accounting.
 */
final class ProjectBudgetService
{
    public function __construct(protected ProjectService $projectService) {}

    /**
     * @return array<string, mixed>
     */
    public function getBudget(Project $project): array
    {
        $entries = $project->costEntries()->with('createdBy:id,name,image,email')
            ->orderByDesc('incurred_on')->orderByDesc('id')->get();

        return [
            ...$this->summaries(collect([$project]))[$project->id],
            'by_category' => collect(ProjectCostEntry::CATEGORIES)->map(fn (string $label, string $key) => [
                'category' => $key,
                'label' => $label,
                'amount' => round((float) $entries->where('category', $key)->sum('amount'), 2),
            ])->filter(fn (array $row) => $row['amount'] > 0)->values()->all(),
            'entries' => $entries,
            'can_edit' => $this->canEdit($project),
        ];
    }

    /**
     * Budget, spent, remaining and share used per project, for one query.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, array{amount: float|null, currency: string, spent: float, remaining: float|null, percent_used: int|null}>
     */
    public function summaries(Collection $projects): array
    {
        $spent = $this->spent($projects->pluck('id')->all());

        return $projects->mapWithKeys(function (Project $project) use ($spent) {
            $amount = $project->budget_amount !== null ? (float) $project->budget_amount : null;
            $used = round((float) ($spent[$project->id] ?? 0), 2);

            return [$project->id => [
                'amount' => $amount,
                'currency' => $project->currency ?? config('projects.currency'),
                'spent' => $used,
                'remaining' => $amount !== null ? round($amount - $used, 2) : null,
                'percent_used' => $amount ? (int) floor($used * 100 / $amount) : null,
            ]];
        })->all();
    }

    /**
     * @param  array<int, int>  $projectIds
     * @return Collection<int, float>
     */
    public function spent(array $projectIds): Collection
    {
        return $projectIds ? DB::table('project_cost_entries')
            ->whereIn('project_id', $projectIds)
            ->groupBy('project_id')
            ->selectRaw('project_id, SUM(amount) as spent')
            ->pluck('spent', 'project_id') : collect();
    }

    /**
     * @param  array{budget_amount: float|string|null, currency?: string|null}  $data
     */
    public function updateBudget(Project $project, array $data): array
    {
        $this->assertEditable($project);

        DB::transaction(function () use ($project, $data) {
            $before = ['amount' => $project->budget_amount, 'currency' => $project->currency];
            $project->forceFill([
                'budget_amount' => $data['budget_amount'],
                'currency' => strtoupper($data['currency'] ?? $project->currency ?? config('projects.currency')),
            ])->save();

            if ((string) $before['amount'] !== (string) $project->budget_amount || $before['currency'] !== $project->currency) {
                $this->projectService->record($project, 'budget_changed', ['budget' => [
                    'from' => $before['amount'] !== null ? $before['currency'].' '.number_format((float) $before['amount'], 2) : null,
                    'to' => $project->budget_amount !== null ? $project->currency.' '.number_format((float) $project->budget_amount, 2) : null,
                ]]);
            }
        });

        return $this->getBudget($project->refresh());
    }

    public function storeCost(Project $project, array $data): ProjectCostEntry
    {
        $this->assertEditable($project);

        return DB::transaction(function () use ($project, $data) {
            $entry = $project->costEntries()->create($data);
            $this->projectService->record($project, 'cost_added', ['cost' => ['to' => $this->describe($project, $entry)]]);

            return $entry->load('createdBy:id,name,image,email');
        });
    }

    public function updateCost(Project $project, ProjectCostEntry $entry, array $data): ProjectCostEntry
    {
        $this->assertEditable($project);

        return DB::transaction(function () use ($project, $entry, $data) {
            $before = $this->describe($project, $entry);
            $entry->update($data);
            if ($entry->wasChanged()) {
                $this->projectService->record($project, 'cost_updated', ['cost' => ['from' => $before, 'to' => $this->describe($project, $entry)]]);
            }

            return $entry->load('createdBy:id,name,image,email');
        });
    }

    public function destroyCost(Project $project, ProjectCostEntry $entry): ProjectCostEntry
    {
        $this->assertEditable($project);

        DB::transaction(function () use ($project, $entry) {
            $this->projectService->record($project, 'cost_removed', ['cost' => ['from' => $this->describe($project, $entry)]]);
            $entry->delete();
        });

        return $entry;
    }

    public function canEdit(Project $project): bool
    {
        $user = auth('api')->user();

        return $user->check('project-budget.edit') && $project->isManageableBy($user) && ! $project->isArchived();
    }

    private function assertEditable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new ApiException('Restore this project before changing it.', 422);
        }

        if (! $this->canEdit($project)) {
            throw new ApiException('You are not allowed to change this project\'s budget.', 403);
        }
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(Project $project, ProjectCostEntry $entry): array
    {
        $currency = $project->currency ?? config('projects.currency');

        return ['id' => $entry->id, 'name' => "{$entry->description} ({$currency} ".number_format((float) $entry->amount, 2).')'];
    }
}
