<?php

namespace App\Http\Controllers\v1\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ReportScheduleRequest;
use App\Models\Report\ReportSchedule;
use App\Services\Report\ReportScheduleService;
use Illuminate\Http\JsonResponse;

class ReportScheduleController extends Controller
{
    public function __construct(protected ReportScheduleService $service) {}

    public function index(): JsonResponse
    {
        return successResponse($this->service->getAllReportSchedule()->map(fn (ReportSchedule $schedule) => $this->present($schedule)));
    }

    public function store(ReportScheduleRequest $request): JsonResponse
    {
        $data = $this->service->storeReportSchedule($request->validated());

        return successResponse($this->present($data), 'Report scheduled.', 201);
    }

    public function update(ReportScheduleRequest $request, ReportSchedule $schedule): JsonResponse
    {
        $data = $this->service->updateReportSchedule($request->validated(), $schedule);

        return successResponse($this->present($data), $data->is_active ? 'Schedule saved.' : 'Schedule paused.');
    }

    public function destroy(ReportSchedule $schedule): JsonResponse
    {
        $this->service->destroyReportSchedule($schedule);

        return successResponse(null, 'Schedule deleted.');
    }

    public function send(ReportSchedule $schedule): JsonResponse
    {
        $data = $this->service->sendNow($schedule);

        return successResponse(
            $this->present($data),
            $data->last_status === ReportSchedule::STATUS_SENT ? 'Report sent to your email.' : ($data->last_error ?? 'The report could not be sent.'),
            $data->last_status === ReportSchedule::STATUS_SENT ? 200 : 422,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReportSchedule $schedule): array
    {
        return [
            ...$schedule->only(['id', 'name', 'report', 'period', 'frequency', 'weekday', 'month_day', 'send_time', 'timezone', 'is_active', 'last_status', 'last_error']),
            'filters' => (object) ($schedule->filters ?? []),
            'period_label' => ReportSchedule::PERIODS[$schedule->period] ?? $schedule->period,
            'next_run_at' => $schedule->next_run_at,
            'last_run_at' => $schedule->last_run_at,
        ];
    }
}
