<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskStatusRequest;
use App\Http\Resources\Task\TaskStatusResource;
use App\Models\Task\TaskStatus;
use App\Services\Task\TaskStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TaskStatusController extends Controller
{
    public function __construct(protected TaskStatusService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $data = $this->service->getAllTaskStatus($request->all());

        return TaskStatusResource::collection($data);
    }

    public function store(TaskStatusRequest $request): JsonResponse
    {
        $data = $this->service->storeTaskStatus($request->validated());

        return successResponse(new TaskStatusResource($data), 'Successfully created.', 201);
    }

    public function show(TaskStatus $taskStatus): JsonResponse
    {
        $data = $this->service->showTaskStatus($taskStatus);

        return successResponse(new TaskStatusResource($data));
    }

    public function update(TaskStatusRequest $request, TaskStatus $taskStatus): JsonResponse
    {
        $data = $this->service->updateTaskStatus($request->validated(), $taskStatus);

        return successResponse(new TaskStatusResource($data), 'Successfully updated.');
    }

    public function destroy(TaskStatus $taskStatus): JsonResponse
    {
        $this->service->destroyTaskStatus($taskStatus);

        return successResponse(new TaskStatusResource($taskStatus), 'Successfully deleted');
    }

    public function getActiveTaskStatus(): ResourceCollection|JsonResponse
    {
        $data = $this->service->getAllActiveTaskStatus();

        return TaskStatusResource::collection($data);
    }
}
