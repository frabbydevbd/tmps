<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Models\Project\Project;
use App\Services\Project\ProjectDependencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectDependencyController extends Controller
{
    public function __construct(protected ProjectDependencyService $service) {}

    public function index(Project $project): JsonResponse
    {
        return successResponse($this->service->getDependencies($project));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'depends_on_id' => 'required|integer',
            'note' => 'nullable|string|max:255',
        ]);

        return successResponse($this->service->addDependency($project, (int) $data['depends_on_id'], $data['note'] ?? null), 'Dependency added.', 201);
    }

    public function destroy(Project $project, int $dependsOn): JsonResponse
    {
        return successResponse($this->service->removeDependency($project, $dependsOn), 'Dependency removed.');
    }
}
