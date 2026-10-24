<?php

namespace App\Http\Controllers\v1\Report;

use App\Http\Controllers\Controller;
use App\Services\Report\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(protected ReportService $service) {}

    public function show(Request $request, string $report): JsonResponse
    {
        return successResponse($this->service->{$report}($this->filters($request)));
    }

    /**
     * The same rows as on screen, under the same access rules, as CSV.
     */
    public function export(Request $request, string $report): StreamedResponse
    {
        $filters = $this->filters($request);
        $lines = $this->service->csv($report, $filters);
        $name = "report-{$report}-".($filters['from'] ?? 'month').'-to-'.($filters['to'] ?? 'today').'.csv';

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                // A leading = + - @ would make spreadsheets run the cell as a formula.
                fputcsv($out, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'{$value}" : $value, $line));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'group_by' => ['nullable', Rule::in(['employee', 'project', 'task', 'day'])],
            'project_id' => 'nullable|integer',
            'company_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
            'is_billable' => 'nullable|boolean',
        ]);
    }
}
