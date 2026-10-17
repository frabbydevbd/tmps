<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use Illuminate\Support\Facades\DB;

/**
 * "Blocked by" relationships between tasks of one company. Changes lock the
 * company row so concurrent requests cannot together form a cycle.
 */
final class TaskDependencyService
{
    public function __construct(protected TaskActivityService $activityService) {}

    public function addDependency(Task $task, int $dependsOnId): void
    {
        $this->assertManageable($task);

        if ($dependsOnId === $task->id) {
            throw new ApiException('A task cannot depend on itself.', 422);
        }

        $dependsOn = Task::accessible()->find($dependsOnId);
        if (! $dependsOn) {
            throw new ApiException('The selected task was not found.', 422);
        }

        if ($dependsOn->company_id !== $task->company_id) {
            throw new ApiException('Dependencies must be between tasks of the same company.', 422);
        }

        if ($dependsOn->isArchived()) {
            throw new ApiException('An archived task cannot block other tasks.', 422);
        }

        DB::transaction(function () use ($task, $dependsOn) {
            Company::query()->lockForUpdate()->find($task->company_id);

            if ($task->blockedBy()->withoutGlobalScopes()->whereKey($dependsOn->id)->exists()) {
                throw new ApiException('This dependency already exists.', 422);
            }

            if ($this->dependsOnTransitively($dependsOn->id, $task->id)) {
                throw new ApiException('This dependency would create a circular chain of blocked tasks.', 422);
            }

            $task->blockedBy()->attach($dependsOn->id, ['created_by' => auth('api')->id()]);
            $this->activityService->record($task, 'dependency_added', [
                'depends_on' => ['to' => ['id' => $dependsOn->id, 'name' => $dependsOn->code]],
            ]);
        });
    }

    public function removeDependency(Task $task, int $dependsOnId): void
    {
        $this->assertManageable($task);

        DB::transaction(function () use ($task, $dependsOnId) {
            if (! $task->blockedBy()->withoutGlobalScopes()->detach($dependsOnId)) {
                throw new ApiException('This dependency does not exist.', 404);
            }

            $code = Task::withoutGlobalScopes()->whereKey($dependsOnId)->value('code');
            $this->activityService->record($task, 'dependency_removed', [
                'depends_on' => ['from' => ['id' => $dependsOnId, 'name' => $code]],
            ]);
        });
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
            $frontier = DB::table('task_dependencies')
                ->whereIn('task_id', $frontier)
                ->pluck('depends_on_id')
                ->map(fn ($id) => (int) $id)
                ->diff($visited)
                ->unique()
                ->values()
                ->all();
        }

        return false;
    }

    private function assertManageable(Task $task): void
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before changing it.', 422);
        }

        if (! $task->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this task.', 403);
        }
    }
}
