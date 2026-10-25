<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskSavedViewRequest;
use App\Http\Resources\Task\TaskSavedViewResource;
use App\Models\Task\TaskSavedView;
use App\Services\Task\TaskSavedViewService;
use Illuminate\Http\JsonResponse;

class TaskSavedViewController extends Controller
{
    public function __construct(protected TaskSavedViewService $service) {}

    public function index(): JsonResponse
    {
        $data = $this->service->getAllTaskSavedView();

        return successResponse(TaskSavedViewResource::collection($data));
    }

    /**
     * Teams, departments and companies the user may share views with.
     */
    public function audiences(): JsonResponse
    {
        return successResponse($this->service->audiences());
    }

    public function store(TaskSavedViewRequest $request): JsonResponse
    {
        $data = $this->service->storeTaskSavedView($request->validated());

        return successResponse(new TaskSavedViewResource($data), 'View saved.', 201);
    }

    public function update(TaskSavedViewRequest $request, TaskSavedView $savedView): JsonResponse
    {
        $data = $this->service->updateTaskSavedView($request->validated(), $savedView);

        return successResponse(new TaskSavedViewResource($data), 'View updated.');
    }

    public function destroy(TaskSavedView $savedView): JsonResponse
    {
        $this->service->destroyTaskSavedView($savedView);

        return successResponse(null, 'View deleted.');
    }
}
