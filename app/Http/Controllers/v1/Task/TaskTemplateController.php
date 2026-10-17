<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskTemplateRequest;
use App\Http\Resources\Task\TaskTemplateResource;
use App\Models\Task\Task;
use App\Models\Task\TaskTemplate;
use App\Services\Task\TaskTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TaskTemplateController extends Controller
{
    public function __construct(protected TaskTemplateService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        return TaskTemplateResource::collection($this->service->getAllTaskTemplate($request->all()));
    }

    public function store(TaskTemplateRequest $request): JsonResponse
    {
        $data = $this->service->storeTaskTemplate($request->validated());

        return successResponse(new TaskTemplateResource($data), 'Successfully created.', 201);
    }

    public function show(TaskTemplate $taskTemplate): JsonResponse
    {
        return successResponse(new TaskTemplateResource($this->service->showTaskTemplate($taskTemplate)));
    }

    public function update(TaskTemplateRequest $request, TaskTemplate $taskTemplate): JsonResponse
    {
        $data = $this->service->updateTaskTemplate($request->validated(), $taskTemplate);

        return successResponse(new TaskTemplateResource($data), 'Successfully updated.');
    }

    public function destroy(TaskTemplate $taskTemplate): JsonResponse
    {
        $this->service->destroyTaskTemplate($taskTemplate);

        return successResponse(new TaskTemplateResource($taskTemplate), 'Successfully deleted');
    }

    public function getActiveTaskTemplate(Request $request): ResourceCollection|JsonResponse
    {
        $companyId = $request->validate(['company_id' => 'nullable|integer'])['company_id'] ?? null;

        return TaskTemplateResource::collection($this->service->getAllActiveTaskTemplate($companyId));
    }

    public function draft(Request $request, TaskTemplate $taskTemplate): JsonResponse
    {
        $companyId = $request->validate(['company_id' => 'nullable|integer'])['company_id'] ?? null;

        return successResponse($this->service->draftFromTemplate($taskTemplate, $companyId));
    }

    public function saveFromTask(Request $request, Task $task): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        return successResponse(new TaskTemplateResource($this->service->saveTaskAsTemplate($task, $data)), 'Template saved.', 201);
    }
}
