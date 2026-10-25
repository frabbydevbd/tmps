<?php

namespace App\Http\Controllers\v1\Project;

use App\Http\Controllers\Controller;
use App\Http\Resources\Project\ProjectResource;
use App\Models\Project\Project;
use App\Services\Project\ProjectPortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;

class ProjectPortfolioController extends Controller
{
    public function __construct(protected ProjectPortfolioService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $data = $request->validate([
            'search_data' => 'nullable|string|max:255',
            'status' => 'nullable|array',
            'status.*' => [Rule::in(array_keys(Project::STATUSES))],
            'health' => 'nullable|array',
            'health.*' => 'in:on_track,at_risk,off_track,none',
            'manager_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'company_id' => 'nullable|integer',
            'end_from' => 'nullable|date_format:Y-m-d',
            'end_to' => 'nullable|date_format:Y-m-d|after_or_equal:end_from',
            'archived' => 'nullable|in:with,only',
            'sort_by' => 'nullable|in:name,planned_end_date,health,progress',
            'sort_direction' => 'nullable|in:asc,desc',
            'paginate' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $portfolio = $this->service->getPortfolio($data);

        return ProjectResource::collection($portfolio['projects'])
            ->additional(['summary' => $portfolio['summary'], 'truncated' => $portfolio['truncated']]);
    }
}
