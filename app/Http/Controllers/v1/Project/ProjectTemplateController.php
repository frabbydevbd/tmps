<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Resources\Project\ProjectResource;
use App\Http\Resources\Project\ProjectTemplateResource;
use App\Models\Project\Project;
use App\Models\Project\ProjectTemplate;
use App\Services\Project\ProjectTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;

class ProjectTemplateController extends Controller
{
    public function __construct(protected ProjectTemplateService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        return ProjectTemplateResource::collection($this->service->getAllTemplate($request->all()));
    }

    public function update(Request $request, ProjectTemplate $projectTemplate): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:5000',
            'company_id' => ['sometimes', 'nullable', 'integer', Rule::exists('companies', 'id')],
            'is_active' => 'sometimes|boolean',
        ]);

        return successResponse(new ProjectTemplateResource($this->service->updateTemplate($projectTemplate, $data)), 'Successfully updated.');
    }

    public function destroy(ProjectTemplate $projectTemplate): JsonResponse
    {
        $this->service->destroyTemplate($projectTemplate);

        return successResponse(new ProjectTemplateResource($projectTemplate), 'Successfully deleted');
    }

    public function getActiveTemplate(): JsonResponse
    {
        return successResponse(ProjectTemplateResource::collection($this->service->getAllActiveTemplate()));
    }

    public function saveFromProject(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
        ]);

        return successResponse(new ProjectTemplateResource($this->service->saveAsTemplate($project, $data)), 'Saved as a template.', 201);
    }

    public function createProject(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template_id' => 'required|integer',
            'name' => 'required|string|max:255',
            'planned_start_date' => 'nullable|date_format:Y-m-d',
            'manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'member_ids' => 'nullable|array|max:100',
            'member_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')],
            'request_id' => 'nullable|string|max:64',
        ]);

        return successResponse(new ProjectResource($this->service->createFromTemplate($data)), 'Project created from the template.', 201);
    }

    public function duplicate(Request $request, Project $project): JsonResponse
    {
        $options = $request->validate([
            'name' => 'required|string|max:255',
            'planned_start_date' => 'nullable|date_format:Y-m-d',
            'include_members' => 'boolean',
            'include_milestones' => 'boolean',
            'include_tasks' => 'boolean',
            'request_id' => 'nullable|string|max:64',
        ]);

        return successResponse(new ProjectResource($this->service->duplicate($project, $options)), 'Project duplicated.', 201);
    }
}
