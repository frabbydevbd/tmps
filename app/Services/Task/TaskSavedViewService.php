<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\TaskSavedView;
use Illuminate\Support\Collection;

final class TaskSavedViewService
{
    /**
     * The current user's views, by name.
     */
    public function getAllTaskSavedView(): Collection
    {
        return TaskSavedView::where('user_id', auth('api')->id())->orderBy('name')->get();
    }

    public function storeTaskSavedView(array $data): TaskSavedView
    {
        $userId = auth('api')->id();
        if (TaskSavedView::where('user_id', $userId)->count() >= TaskSavedView::MAX_PER_USER) {
            throw new ApiException('You can save up to '.TaskSavedView::MAX_PER_USER.' views. Delete one you no longer use first.', 422);
        }

        return TaskSavedView::create([...$this->attributes($data), 'user_id' => $userId]);
    }

    public function updateTaskSavedView(array $data, TaskSavedView $savedView): TaskSavedView
    {
        $savedView->update($this->attributes($data));

        return $savedView;
    }

    public function destroyTaskSavedView(TaskSavedView $savedView): void
    {
        $savedView->delete();
    }

    /**
     * Empty filters are dropped so a view stores only what narrows the list.
     *
     * @return array{name: string, layout: string, group_by: ?string, filters: array<string, mixed>}
     */
    private function attributes(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'layout' => $data['layout'],
            'group_by' => $data['group_by'] ?? null,
            'filters' => array_filter($data['filters'] ?? [], fn ($value) => $value !== null && $value !== '' && $value !== false),
        ];
    }
}
