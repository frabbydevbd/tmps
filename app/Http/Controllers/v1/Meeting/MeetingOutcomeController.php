<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Resources\Meeting\MeetingDecisionResource;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingDecision;
use App\Models\Meeting\MeetingRisk;
use App\Services\Meeting\MeetingOutcomeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;

class MeetingOutcomeController extends Controller
{
    public function __construct(protected MeetingOutcomeService $service) {}

    public function decisionLog(Request $request): ResourceCollection|JsonResponse
    {
        $data = $request->validate([
            'search_data' => 'nullable|string|max:255',
            'status' => 'nullable|array',
            'status.*' => [Rule::in(array_keys(MeetingDecision::STATUSES))],
            'owner_id' => 'nullable|integer',
            'project_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'paginate' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);

        return MeetingDecisionResource::collection($this->service->getDecisionLog($data));
    }

    public function storeDecision(Request $request, Meeting $meeting): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->storeDecision($meeting, $this->decisionRules($request, true))), 'Decision recorded.', 201);
    }

    public function updateDecision(Request $request, Meeting $meeting, MeetingDecision $decision): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->updateDecision($meeting, $decision, $this->decisionRules($request, false))), 'Decision updated.');
    }

    public function destroyDecision(Meeting $meeting, MeetingDecision $decision): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->destroyDecision($meeting, $decision)), 'Decision removed.');
    }

    public function storeRisk(Request $request, Meeting $meeting): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->storeRisk($meeting, $this->riskRules($request, true))), 'Recorded.', 201);
    }

    public function updateRisk(Request $request, Meeting $meeting, MeetingRisk $risk): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->updateRisk($meeting, $risk, $this->riskRules($request, false))), 'Updated.');
    }

    public function destroyRisk(Meeting $meeting, MeetingRisk $risk): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->destroyRisk($meeting, $risk)), 'Removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function decisionRules(Request $request, bool $isNew): array
    {
        $presence = $isNew ? 'required' : 'sometimes';

        return $request->validate([
            'statement' => [$presence, 'string', 'max:2000'],
            'rationale' => 'nullable|string|max:5000',
            'owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'agenda_item_id' => 'nullable|integer',
            'decided_on' => 'nullable|date_format:Y-m-d',
            'task_id' => 'nullable|integer',
            'status' => [$isNew ? 'prohibited' : 'sometimes', Rule::in(array_keys(MeetingDecision::STATUSES))],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function riskRules(Request $request, bool $isNew): array
    {
        $presence = $isNew ? 'required' : 'sometimes';

        return $request->validate([
            'kind' => [$presence, Rule::in(array_keys(MeetingRisk::KINDS))],
            'title' => [$presence, 'string', 'max:500'],
            'description' => 'nullable|string|max:5000',
            'severity' => ['sometimes', Rule::in(array_keys(MeetingRisk::SEVERITIES))],
            'owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'agenda_item_id' => 'nullable|integer',
            'status' => [$isNew ? 'prohibited' : 'sometimes', Rule::in(array_keys(MeetingRisk::STATUSES))],
        ]);
    }
}
