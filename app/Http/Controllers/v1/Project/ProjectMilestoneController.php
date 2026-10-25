<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\ProjectMilestoneRequest;
use App\Http\Resources\Project\ProjectMilestoneResource;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Services\Project\ProjectMilestoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectMilestoneController extends Controller
{
    public function __construct(protected ProjectMilestoneService $service) {}

    public function index(Project $project): JsonResponse
    {
        $data = $this->service->getAllMilestone($project);

        return successResponse(ProjectMilestoneResource::collection($data));
    }

    public function store(ProjectMilestoneRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->storeMilestone($project, $request->validated());

        return successResponse(new ProjectMilestoneResource($data), 'Milestone added.', 201);
    }

    public function update(ProjectMilestoneRequest $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        $data = $this->service->updateMilestone($project, $milestone, $request->validated());

        return successResponse(new ProjectMilestoneResource($data), 'Milestone updated.');
    }

    public function destroy(Project $project, ProjectMilestone $milestone): JsonResponse
    {
        $data = $this->service->destroyMilestone($project, $milestone);

        return successResponse(new ProjectMilestoneResource($data), 'Milestone removed.');
    }

    public function getActiveMilestone(Request $request): JsonResponse
    {
        $filters = $request->validate(['project_id' => 'required|integer']);

        return successResponse($this->service->getAllActiveMilestone($filters));
    }
}
