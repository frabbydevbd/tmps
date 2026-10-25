<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\ProjectCostEntryRequest;
use App\Http\Resources\Project\ProjectCostEntryResource;
use App\Models\Project\Project;
use App\Models\Project\ProjectCostEntry;
use App\Services\Project\ProjectBudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectBudgetController extends Controller
{
    public function __construct(protected ProjectBudgetService $service) {}

    public function show(Project $project): JsonResponse
    {
        return successResponse($this->present($this->service->getBudget($project)));
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'budget_amount' => 'present|nullable|numeric|min:0|max:9999999999999',
            'currency' => 'nullable|string|size:3|alpha',
        ]);

        return successResponse($this->present($this->service->updateBudget($project, $data)), 'Budget saved.');
    }

    public function storeCost(ProjectCostEntryRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->storeCost($project, $request->validated());

        return successResponse(new ProjectCostEntryResource($data), 'Cost recorded.', 201);
    }

    public function updateCost(ProjectCostEntryRequest $request, Project $project, ProjectCostEntry $cost): JsonResponse
    {
        $data = $this->service->updateCost($project, $cost, $request->validated());

        return successResponse(new ProjectCostEntryResource($data), 'Cost updated.');
    }

    public function destroyCost(Project $project, ProjectCostEntry $cost): JsonResponse
    {
        $data = $this->service->destroyCost($project, $cost);

        return successResponse(new ProjectCostEntryResource($data), 'Cost removed.');
    }

    /**
     * @param  array<string, mixed>  $budget
     * @return array<string, mixed>
     */
    private function present(array $budget): array
    {
        return [...$budget, 'entries' => ProjectCostEntryResource::collection($budget['entries'])];
    }
}
