<?php

namespace App\Http\Controllers\v1\TimeTracking;

use App\Http\Controllers\Controller;
use App\Models\TimeTracking\Timesheet;
use App\Services\TimeTracking\TimesheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TimesheetController extends Controller
{
    public function __construct(protected TimesheetService $service) {}

    public function mine(Request $request): JsonResponse
    {
        $date = $request->validate(['week' => 'nullable|date_format:Y-m-d'])['week'] ?? null;

        return successResponse($this->service->mine($date));
    }

    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate(['week_start' => 'required|date_format:Y-m-d', 'note' => 'nullable|string|max:1000']);

        return successResponse($this->service->submit($data['week_start'], $data['note'] ?? null), 'Timesheet submitted.');
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate(['week_start' => 'required|date_format:Y-m-d']);

        return successResponse($this->service->withdraw($data['week_start']), 'Timesheet taken back.');
    }

    public function approvals(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => 'nullable|array',
            'status.*' => [Rule::in(array_keys(Timesheet::STATUSES))],
            'paginate' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $sheets = $this->service->approvals($data);

        return response()->json([
            'data' => $sheets->getCollection()->map(fn (Timesheet $sheet) => [
                'id' => $sheet->id,
                'employee' => $sheet->employee?->only(['id', 'name', 'code']),
                'department' => $sheet->employee?->department?->name,
                'week_start' => $sheet->week_start->toDateString(),
                'status' => ['value' => $sheet->status, 'label' => Timesheet::STATUSES[$sheet->status]],
                'total_minutes' => $sheet->total_minutes,
                'submitted_at' => $sheet->submitted_at,
                'decidedBy' => $sheet->decidedBy?->only(['id', 'name']),
                'decided_at' => $sheet->decided_at,
            ])->values(),
            'meta' => [
                'current_page' => $sheets->currentPage(),
                'last_page' => $sheets->lastPage(),
                'per_page' => $sheets->perPage(),
                'total' => $sheets->total(),
            ],
        ]);
    }

    public function show(Timesheet $timesheet): JsonResponse
    {
        return successResponse($this->service->show($timesheet));
    }

    public function approve(Timesheet $timesheet): JsonResponse
    {
        return successResponse($this->service->approve($timesheet), 'Timesheet approved.');
    }

    public function reject(Request $request, Timesheet $timesheet): JsonResponse
    {
        $note = $request->validate(['note' => 'required|string|max:1000'])['note'];

        return successResponse($this->service->reject($timesheet, $note), 'Timesheet sent back.');
    }

    public function reopen(Request $request, Timesheet $timesheet): JsonResponse
    {
        $note = $request->validate(['note' => 'required|string|max:1000'])['note'];

        return successResponse($this->service->reopen($timesheet, $note), 'Timesheet reopened for corrections.');
    }

    public function locks(): JsonResponse
    {
        return successResponse($this->service->locks());
    }

    public function setLock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => 'required|integer|exists:companies,id',
            'locked_until' => 'present|nullable|date_format:Y-m-d',
            'reason' => 'nullable|string|max:500',
        ]);

        return successResponse($this->service->setLock((int) $data['company_id'], $data['locked_until'], $data['reason'] ?? null), 'Lock date saved.');
    }
}
