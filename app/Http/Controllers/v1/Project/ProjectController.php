<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\ProjectRequest;
use App\Http\Requests\Project\ProjectStatusRequest;
use App\Http\Resources\Project\ProjectActivityResource;
use App\Http\Resources\Project\ProjectResource;
use App\Models\Project\Project;
use App\Services\Project\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ProjectController extends Controller
{
    public function __construct(protected ProjectService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $data = $this->service->getAllProject($request->all());

        return ProjectResource::collection($data);
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        $data = $this->service->storeProject($request->validated());

        return successResponse(new ProjectResource($data), 'Successfully created.', 201);
    }

    public function show(Project $project): JsonResponse
    {
        $data = $this->service->showProject($project);

        return successResponse(new ProjectResource($data));
    }

    public function update(ProjectRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->updateProject($request->validated(), $project);

        return successResponse(new ProjectResource($data), 'Successfully updated.');
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $reason = $request->validate(['reason' => 'nullable|string|max:1000'])['reason'] ?? null;
        $data = $this->service->archiveProject($project, $reason);

        return successResponse(new ProjectResource($data), 'Successfully archived.');
    }

    public function restore(Project $project): JsonResponse
    {
        $data = $this->service->restoreProject($project);

        return successResponse(new ProjectResource($data), 'Successfully restored.');
    }

    public function status(ProjectStatusRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->changeStatus($project, $request->validated());

        return successResponse(new ProjectResource($data), 'Status updated.');
    }

    public function activities(Request $request, Project $project): ResourceCollection|JsonResponse
    {
        $data = $this->service->getProjectActivities($project, $request->all());

        return ProjectActivityResource::collection($data);
    }

    public function getActiveProject(Request $request): ResourceCollection|JsonResponse
    {
        $filters = $request->validate(['search_data' => 'nullable|string|max:255']);
        $data = $this->service->getAllActiveProject($filters);

        return ProjectResource::collection($data);
    }
}
