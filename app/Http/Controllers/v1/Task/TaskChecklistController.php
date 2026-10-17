<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskChecklistItemRequest;
use App\Http\Resources\Task\TaskChecklistItemResource;
use App\Models\Task\Task;
use App\Models\Task\TaskChecklistItem;
use App\Services\Task\TaskChecklistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskChecklistController extends Controller
{
    public function __construct(protected TaskChecklistService $service) {}

    public function store(TaskChecklistItemRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->storeItem($task, $request->validated());

        return successResponse(new TaskChecklistItemResource($data), 'Checklist item added.', 201);
    }

    public function update(TaskChecklistItemRequest $request, Task $task, TaskChecklistItem $checklistItem): JsonResponse
    {
        $data = $this->service->updateItem($task, $checklistItem, $request->validated());

        return successResponse(new TaskChecklistItemResource($data), 'Checklist item updated.');
    }

    public function destroy(Task $task, TaskChecklistItem $checklistItem): JsonResponse
    {
        $this->service->destroyItem($task, $checklistItem);

        return successResponse(new TaskChecklistItemResource($checklistItem), 'Checklist item removed.');
    }

    public function reorder(Request $request, Task $task): JsonResponse
    {
        $data = $request->validate([
            'item_ids' => 'required|array',
            'item_ids.*' => 'integer|distinct',
        ]);

        return successResponse(
            TaskChecklistItemResource::collection($this->service->reorderItems($task, $data['item_ids'])),
            'Checklist reordered.'
        );
    }
}
