<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Project\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Waits on" links between projects. Adding one needs the right to manage
 * the waiting project and to see the other one. A linked project the viewer
 * cannot see is listed without any of its details.
 */
final class ProjectDependencyService
{
    public function __construct(protected ProjectService $projectService) {}

    /**
     * @return array{depends_on: array<int, array<string, mixed>>, blocking: array<int, array<string, mixed>>, can_edit: bool}
     */
    public function getDependencies(Project $project): array
    {
        $links = DB::table('project_dependencies')
            ->where('project_id', $project->id)
            ->orWhere('depends_on_id', $project->id)
            ->orderBy('id')
            ->get();

        $otherIds = $links->map(fn ($link) => (int) ($link->project_id === $project->id ? $link->depends_on_id : $link->project_id))->unique()->values()->all();
        $visible = Project::accessible()->whereIn('projects.id', $otherIds ?: [0])
            ->with('manager:id,name')
            ->get()
            ->keyBy('id');
        $this->projectService->addFigures($visible->values());

        $describe = function (int $otherId, object $link) use ($visible) {
            $other = $visible->get($otherId);

            return $other ? [
                'project_id' => $other->id,
                'is_visible' => true,
                'code' => $other->code,
                'name' => $other->name,
                'status' => ['value' => $other->status, 'label' => Project::STATUSES[$other->status] ?? $other->status],
                'planned_end_date' => $other->planned_end_date?->toDateString(),
                'is_late' => $this->isLate($other),
                'health' => $other->health ? ['level' => $other->health['level'], 'label' => $other->health['label']] : null,
                'note' => $link->note,
            ] : ['project_id' => null, 'is_visible' => false, 'note' => null];
        };

        return [
            'depends_on' => $links->where('project_id', $project->id)->map(fn ($link) => $describe((int) $link->depends_on_id, $link))->values()->all(),
            'blocking' => $links->where('depends_on_id', $project->id)->map(fn ($link) => $describe((int) $link->project_id, $link))->values()->all(),
            'can_edit' => ! $project->isArchived() && $project->isManageableBy(auth('api')->user()),
        ];
    }

    public function addDependency(Project $project, int $dependsOnId, ?string $note): array
    {
        $this->assertManageable($project);
        if ($dependsOnId === $project->id) {
            throw new ApiException('A project cannot depend on itself.', 422);
        }

        $dependsOn = Project::accessible()->find($dependsOnId);
        if (! $dependsOn) {
            throw new ApiException('The selected project was not found.', 422);
        }

        DB::transaction(function () use ($project, $dependsOn, $note) {
            // Both rows in id order, so two opposite links added at once wait for each other.
            Project::query()->whereIn('id', [$project->id, $dependsOn->id])->orderBy('id')->lockForUpdate()->get();

            if (DB::table('project_dependencies')->where('project_id', $project->id)->where('depends_on_id', $dependsOn->id)->exists()) {
                throw new ApiException('This dependency already exists.', 422);
            }

            if ($this->dependsOnTransitively($dependsOn->id, $project->id)) {
                throw new ApiException('This dependency would create a circular chain of projects.', 422);
            }

            DB::table('project_dependencies')->insert([
                'project_id' => $project->id,
                'depends_on_id' => $dependsOn->id,
                'note' => $note,
                'created_by' => auth('api')->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->projectService->record($project, 'dependency_added', ['depends_on' => ['to' => ['id' => $dependsOn->id, 'name' => $dependsOn->code]]], $note);
        });

        return $this->getDependencies($project);
    }

    public function removeDependency(Project $project, int $dependsOnId): array
    {
        $this->assertManageable($project);

        DB::transaction(function () use ($project, $dependsOnId) {
            $removed = DB::table('project_dependencies')->where('project_id', $project->id)->where('depends_on_id', $dependsOnId)->delete();
            if (! $removed) {
                throw new ApiException('This dependency does not exist.', 404);
            }

            $code = DB::table('projects')->where('id', $dependsOnId)->value('code');
            $this->projectService->record($project, 'dependency_removed', ['depends_on' => ['from' => ['id' => $dependsOnId, 'name' => $code]]]);
        });

        return $this->getDependencies($project);
    }

    /**
     * How many projects each project waits on that are unfinished and past
     * their planned end. Counts only, so nothing about them leaks.
     *
     * @param  array<int, int>  $projectIds
     * @return Collection<int, int>
     */
    public static function lateUpstreamCounts(array $projectIds): Collection
    {
        return $projectIds ? DB::table('project_dependencies')
            ->join('projects as upstream', 'upstream.id', '=', 'project_dependencies.depends_on_id')
            ->whereIn('project_dependencies.project_id', $projectIds)
            ->whereNull('upstream.archived_at')
            ->whereNotIn('upstream.status', Project::CLOSED_STATUSES)
            ->where('upstream.planned_end_date', '<', now()->toDateString())
            ->groupBy('project_dependencies.project_id')
            ->selectRaw('project_dependencies.project_id, COUNT(*) as late')
            ->pluck('late', 'project_id') : collect();
    }

    private function isLate(Project $project): bool
    {
        return ! $project->isClosed() && ! $project->isArchived()
            && $project->planned_end_date !== null && $project->planned_end_date->lt(today());
    }

    /**
     * Whether $fromId already waits, directly or indirectly, on $targetId.
     */
    private function dependsOnTransitively(int $fromId, int $targetId): bool
    {
        $visited = [];
        $frontier = [$fromId];

        while ($frontier) {
            if (in_array($targetId, $frontier, true)) {
                return true;
            }

            $visited = array_merge($visited, $frontier);
            $frontier = DB::table('project_dependencies')
                ->whereIn('project_id', $frontier)
                ->pluck('depends_on_id')
                ->map(fn ($id) => (int) $id)
                ->diff($visited)
                ->unique()
                ->values()
                ->all();
        }

        return false;
    }

    private function assertManageable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new ApiException('Restore this project before changing it.', 422);
        }

        if (! $project->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this project.', 403);
        }
    }
}
