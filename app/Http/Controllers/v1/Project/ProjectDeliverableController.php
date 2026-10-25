<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\ProjectDeliverableRequest;
use App\Http\Resources\Project\ProjectDeliverableResource;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Services\Project\ProjectDeliverableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectDeliverableController extends Controller
{
    public function __construct(protected ProjectDeliverableService $service) {}

    public function index(Project $project): JsonResponse
    {
        return successResponse(ProjectDeliverableResource::collection($this->service->getAllDeliverable($project)));
    }

    public function store(ProjectDeliverableRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->storeDeliverable($project, $request->validated());

        return successResponse(new ProjectDeliverableResource($data), 'Deliverable added.', 201);
    }

    public function update(ProjectDeliverableRequest $request, Project $project, ProjectDeliverable $deliverable): JsonResponse
    {
        $data = $this->service->updateDeliverable($project, $deliverable, $request->validated());

        return successResponse(new ProjectDeliverableResource($data), 'Deliverable updated.');
    }

    public function status(Request $request, Project $project, ProjectDeliverable $deliverable): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ProjectDeliverable::STATUSES))],
            'note' => 'nullable|string|max:2000',
        ]);

        return successResponse(new ProjectDeliverableResource($this->service->changeStatus($project, $deliverable, $data)), 'Status updated.');
    }

    public function destroy(Project $project, ProjectDeliverable $deliverable): JsonResponse
    {
        $data = $this->service->destroyDeliverable($project, $deliverable);

        return successResponse(new ProjectDeliverableResource($data), 'Deliverable removed.');
    }
}
