<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\TaskStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TaskStatusService
{
    public function getAllTaskStatus(array $data): LengthAwarePaginator
    {
        return TaskStatus::with([
            'nextStatuses:id,name,category,color',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->dataFilter($data)
            ->orderBy('display_order')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTaskStatus(array $data): TaskStatus
    {
        return DB::transaction(function () use ($data) {
            $nextStatusIds = $data['next_status_ids'] ?? [];
            unset($data['next_status_ids']);

            $data['display_order'] = (int) TaskStatus::max('display_order') + 1;
            if (! TaskStatus::where('is_default', true)->exists()) {
                $data['is_default'] = true;
            }
            $this->assertValidDefault($data);

            if (! empty($data['is_default'])) {
                TaskStatus::where('is_default', true)->update(['is_default' => false]);
            }

            $taskStatus = TaskStatus::create($data);
            $taskStatus->nextStatuses()->sync($nextStatusIds);

            return $this->loadData($taskStatus);
        });
    }

    public function showTaskStatus(TaskStatus $taskStatus): TaskStatus
    {
        return $this->loadData($taskStatus);
    }

    public function updateTaskStatus(array $data, TaskStatus $taskStatus): TaskStatus
    {
        return DB::transaction(function () use ($data, $taskStatus) {
            $nextStatusIds = array_diff($data['next_status_ids'] ?? [], [$taskStatus->id]);
            unset($data['next_status_ids']);

            if ($taskStatus->is_default && empty($data['is_default'])) {
                throw new ApiException('A default status is required. Mark another status as default instead.', 422);
            }
            $this->assertValidDefault($data);

            if (! empty($data['is_default']) && ! $taskStatus->is_default) {
                TaskStatus::where('is_default', true)->update(['is_default' => false]);
            }

            $taskStatus->update($data);
            $taskStatus->nextStatuses()->sync($nextStatusIds);

            return $this->loadData($taskStatus);
        });
    }

    public function destroyTaskStatus(TaskStatus $taskStatus): bool
    {
        if ($taskStatus->is_default) {
            throw new ApiException('The default status cannot be deleted.', 422);
        }

        if ($taskStatus->tasks()->exists()) {
            throw new ApiException('This status is used by tasks. Deactivate it instead.', 422);
        }

        return $taskStatus->delete();
    }

    public function getAllActiveTaskStatus(): Collection
    {
        return TaskStatus::where('is_active', true)
            ->select('id', 'name', 'category', 'color', 'is_default')
            ->orderBy('display_order')
            ->get();
    }

    /**
     * New tasks start in the default status, so it must be active and open.
     */
    private function assertValidDefault(array $data): void
    {
        if (empty($data['is_default'])) {
            return;
        }

        if (empty($data['is_active'])) {
            throw new ApiException('The default status must be active.', 422);
        }

        if (in_array($data['category'], TaskStatus::CLOSED_CATEGORIES, true)) {
            throw new ApiException('A done or cancelled status cannot be the default.', 422);
        }
    }

    private function loadData(TaskStatus $taskStatus): TaskStatus
    {
        return $taskStatus->load([
            'nextStatuses:id,name,category,color',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
