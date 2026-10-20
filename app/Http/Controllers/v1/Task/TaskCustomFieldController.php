<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskCustomFieldRequest;
use App\Http\Requests\Task\TaskCustomFieldValuesRequest;
use App\Http\Resources\Task\TaskCustomFieldResource;
use App\Models\Task\Task;
use App\Models\Task\TaskCustomField;
use App\Services\Task\TaskCustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TaskCustomFieldController extends Controller
{
    public function __construct(protected TaskCustomFieldService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $data = $this->service->getAllTaskCustomField($request->all());

        return TaskCustomFieldResource::collection($data);
    }

    public function store(TaskCustomFieldRequest $request): JsonResponse
    {
        $data = $this->service->storeTaskCustomField($request->validated());

        return successResponse(new TaskCustomFieldResource($data), 'Successfully created.', 201);
    }

    public function show(TaskCustomField $taskCustomField): JsonResponse
    {
        $data = $this->service->showTaskCustomField($taskCustomField);

        return successResponse(new TaskCustomFieldResource($data));
    }

    public function update(TaskCustomFieldRequest $request, TaskCustomField $taskCustomField): JsonResponse
    {
        $data = $this->service->updateTaskCustomField($request->validated(), $taskCustomField);

        return successResponse(new TaskCustomFieldResource($data), 'Successfully updated.');
    }

    public function destroy(TaskCustomField $taskCustomField): JsonResponse
    {
        $this->service->destroyTaskCustomField($taskCustomField);

        return successResponse(new TaskCustomFieldResource($taskCustomField), 'Successfully deleted');
    }

    public function getActiveTaskCustomField(Request $request): JsonResponse
    {
        $filters = $request->validate(['company_id' => 'nullable|integer']);

        return successResponse(TaskCustomFieldResource::collection($this->service->getAllActiveTaskCustomField($filters)));
    }

    public function updateValues(TaskCustomFieldValuesRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->updateTaskValues($task, $request->validated()['values']);

        return successResponse($data, 'Saved.');
    }
}
