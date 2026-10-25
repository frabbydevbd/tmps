<?php

namespace App\Http\Controllers\v1\Insight;

use App\Http\Controllers\Controller;
use App\Models\Insight\RiskAcknowledgement;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Services\Insight\ProjectSummaryService;
use App\Services\Insight\RiskDetectionService;
use App\Services\Insight\ScheduleSuggestionService;
use App\Services\Insight\TaskQueryInterpreter;
use App\Services\Insight\WorkloadRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Rules-based help: suggestions, summaries and risks worked out from the
 * app's own data by documented rules. No external AI service is used.
 */
class InsightController extends Controller
{
    public function interpret(Request $request, TaskQueryInterpreter $interpreter): JsonResponse
    {
        $query = $request->validate(['q' => 'required|string|max:200'])['q'];

        return successResponse([...$interpreter->interpret($query), 'examples' => TaskQueryInterpreter::EXAMPLES]);
    }

    public function scheduleSuggestion(Request $request, Task $task, ScheduleSuggestionService $service): JsonResponse
    {
        $assigneeId = $request->validate(['assignee_id' => 'nullable|integer'])['assignee_id'] ?? null;
        $task->loadMissing('status');

        return successResponse($service->suggest($task, $assigneeId));
    }

    public function projectSummary(Project $project, ProjectSummaryService $service): JsonResponse
    {
        return successResponse($service->summarize($project));
    }

    public function workloadRecommendations(Request $request, WorkloadRecommendationService $service): JsonResponse
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'company_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'team_id' => 'nullable|integer',
        ]);

        return successResponse($service->recommend($data));
    }

    public function risks(Request $request, RiskDetectionService $service): JsonResponse
    {
        $filters = $request->validate([
            'rule' => ['nullable', Rule::in(array_keys(RiskDetectionService::RULES))],
            'project_id' => 'nullable|integer',
            'state' => 'nullable|in:active,acknowledged,dismissed,all',
        ]);

        return successResponse($service->list($filters));
    }

    public function respondToRisk(Request $request, RiskDetectionService $service): JsonResponse
    {
        $data = $request->validate([
            'key' => 'required|string|max:191',
            'action' => ['required', Rule::in(RiskAcknowledgement::ACTIONS)],
            'note' => 'nullable|string|max:500',
            'until' => 'nullable|date_format:Y-m-d|after:today',
        ]);
        $messages = [
            RiskAcknowledgement::ACKNOWLEDGED => 'Risk acknowledged.',
            RiskAcknowledgement::DISMISSED => 'Risk dismissed.',
            RiskAcknowledgement::REOPENED => 'Risk reopened.',
        ];

        return successResponse($service->respond($data), $messages[$data['action']]);
    }

    public function riskHistory(Request $request, RiskDetectionService $service): JsonResponse
    {
        return successResponse($service->history($request->validate(['key' => 'required|string|max:191'])['key']));
    }
}
