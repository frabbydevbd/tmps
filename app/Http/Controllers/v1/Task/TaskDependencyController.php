<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Resources\Task\TaskResource;
use App\Models\Task\Task;
use App\Services\Task\TaskDependencyService;
use App\Services\Task\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskDependencyController extends Controller
{
    public function __construct(
        protected TaskDependencyService $service,
        protected TaskService $taskService,
    ) {}

    public function store(Request $request, Task $task): JsonResponse
    {
        $data = $request->validate(['depends_on_id' => 'required|integer']);
        $this->service->addDependency($task, (int) $data['depends_on_id']);

        return successResponse(new TaskResource($this->taskService->showTask($task->refresh())), 'Dependency added.', 201);
    }

    public function destroy(Task $task, int $dependsOn): JsonResponse
    {
        $this->service->removeDependency($task, $dependsOn);

        return successResponse(new TaskResource($this->taskService->showTask($task->refresh())), 'Dependency removed.');
    }
}
