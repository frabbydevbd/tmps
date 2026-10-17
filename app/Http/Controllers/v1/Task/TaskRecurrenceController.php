<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskRecurrenceRequest;
use App\Http\Resources\Task\TaskResource;
use App\Models\Task\Task;
use App\Services\Task\TaskRecurrenceService;
use Illuminate\Http\JsonResponse;

class TaskRecurrenceController extends Controller
{
    public function __construct(protected TaskRecurrenceService $service) {}

    public function update(TaskRecurrenceRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->setRecurrence($task, $request->validated());

        return successResponse(new TaskResource($data), 'Repeat settings saved.');
    }

    public function destroy(Task $task): JsonResponse
    {
        $data = $this->service->stopRecurrence($task);

        return successResponse(new TaskResource($data), 'The series was stopped. Existing occurrences are kept.');
    }

    public function preview(TaskRecurrenceRequest $request, Task $task): JsonResponse
    {
        return successResponse($this->service->preview($task, $request->validated()));
    }
}
