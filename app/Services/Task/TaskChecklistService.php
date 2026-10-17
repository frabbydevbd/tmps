<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\Task\TaskChecklistItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Checklist items are execution work, so anyone who may move the task
 * through its workflow (managers and supporting members) may change them.
 */
final class TaskChecklistService
{
    public function __construct(protected TaskActivityService $activityService) {}

    public function storeItem(Task $task, array $data): TaskChecklistItem
    {
        $this->assertChangeable($task);

        return DB::transaction(function () use ($task, $data) {
            $item = $task->checklistItems()->create([
                'title' => $data['title'],
                'display_order' => (int) $task->checklistItems()->max('display_order') + 1,
            ]);
            $this->activityService->record($task, 'checklist_item_added', ['checklist_item' => ['to' => $this->describe($item)]]);

            return $item->load('completedBy:id,name,image,email');
        });
    }

    public function updateItem(Task $task, TaskChecklistItem $item, array $data): TaskChecklistItem
    {
        $this->assertChangeable($task);
        $this->assertBelongsToTask($task, $item);

        return DB::transaction(function () use ($task, $item, $data) {
            $previousTitle = $item->title;
            $item->fill(['title' => $data['title'] ?? $item->title]);

            if (array_key_exists('is_completed', $data) && (bool) $data['is_completed'] !== $item->is_completed) {
                $item->forceFill($data['is_completed']
                    ? ['is_completed' => true, 'completed_at' => now(), 'completed_by' => auth('api')->id()]
                    : ['is_completed' => false, 'completed_at' => null, 'completed_by' => null]);
                $event = $data['is_completed'] ? 'checklist_item_completed' : 'checklist_item_reopened';
                $this->activityService->record($task, $event, ['checklist_item' => ['to' => $this->describe($item)]]);
            }

            if ($item->isDirty('title')) {
                $this->activityService->record($task, 'checklist_item_renamed', ['checklist_item' => [
                    'from' => ['id' => $item->id, 'name' => $previousTitle],
                    'to' => $this->describe($item),
                ]]);
            }

            $item->save();

            return $item->load('completedBy:id,name,image,email');
        });
    }

    public function destroyItem(Task $task, TaskChecklistItem $item): bool
    {
        $this->assertChangeable($task);
        $this->assertBelongsToTask($task, $item);

        return DB::transaction(function () use ($task, $item) {
            $this->activityService->record($task, 'checklist_item_removed', ['checklist_item' => ['from' => $this->describe($item)]]);

            return $item->delete();
        });
    }

    /**
     * @param  array<int, int>  $itemIds  every checklist item of the task, in the new order
     */
    public function reorderItems(Task $task, array $itemIds): Collection
    {
        $this->assertChangeable($task);

        $currentIds = $task->checklistItems()->pluck('id')->sort()->values()->all();
        $requestedIds = collect($itemIds)->map(fn ($id) => (int) $id);
        if ($requestedIds->sort()->values()->all() !== $currentIds) {
            throw new ApiException('Send every checklist item of this task exactly once.', 422);
        }

        DB::transaction(function () use ($task, $requestedIds) {
            $requestedIds->each(fn (int $id, int $index) => $task->checklistItems()
                ->whereKey($id)
                ->update(['display_order' => $index + 1]));
        });

        return $task->checklistItems()->with('completedBy:id,name,image,email')->get();
    }

    private function assertChangeable(Task $task): void
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before changing it.', 422);
        }

        if (! $task->isTransitionableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to change the checklist of this task.', 403);
        }
    }

    private function assertBelongsToTask(Task $task, TaskChecklistItem $item): void
    {
        if ($item->task_id !== $task->id) {
            throw new ApiException('Data not found.', 404);
        }
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(TaskChecklistItem $item): array
    {
        return ['id' => $item->id, 'name' => $item->title];
    }
}
