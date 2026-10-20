<?php

namespace App\Http\Controllers\v1\Workload;

use App\Http\Controllers\Controller;
use App\Services\Workload\WorkloadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkloadController extends Controller
{
    public function __construct(protected WorkloadService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d|required_with:to',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'search_data' => 'nullable|string|max:255',
            'employee_id' => 'nullable|array',
            'employee_id.*' => 'integer',
            'company_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'team_id' => 'nullable|integer',
            'status' => 'nullable|array',
            'status.*' => Rule::in(WorkloadService::STATUSES),
            'sort_by' => ['nullable', Rule::in(WorkloadService::SORTS)],
            'page' => 'nullable|integer|min:1',
            'paginate' => 'nullable|integer|min:1|max:100',
        ]);

        $workload = $this->service->getWorkload($filters);
        $rows = $workload['rows'];

        return response()->json([
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'totals' => $workload['totals'],
            'window' => $workload['window'],
        ]);
    }
}
