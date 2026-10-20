<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingAgendaVersion;
use App\Models\Meeting\MeetingPreparationItem;
use App\Services\Meeting\MeetingContentService;
use App\Services\Meeting\MeetingPreparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingPreparationController extends Controller
{
    public function __construct(
        protected MeetingPreparationService $service,
        protected MeetingContentService $content,
    ) {}

    public function storeItem(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:500',
            'owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'is_required' => 'sometimes|boolean',
        ]);

        return successResponse(new MeetingResource($this->service->storeItem($meeting, $data)), 'Checklist item added.', 201);
    }

    public function updateItem(Request $request, Meeting $meeting, MeetingPreparationItem $preparationItem): JsonResponse
    {
        $data = $request->validate([
            'title' => 'sometimes|string|max:500',
            'owner_id' => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')],
            'is_required' => 'sometimes|boolean',
            'is_done' => 'sometimes|boolean',
        ]);

        return successResponse(new MeetingResource($this->service->updateItem($meeting, $preparationItem, $data)), 'Checklist updated.');
    }

    public function destroyItem(Meeting $meeting, MeetingPreparationItem $preparationItem): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->destroyItem($meeting, $preparationItem)), 'Checklist item removed.');
    }

    public function reorderItems(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate(['item_ids' => 'required|array', 'item_ids.*' => 'integer|distinct']);

        return successResponse(new MeetingResource($this->service->reorderItems($meeting, $data['item_ids'])), 'Checklist reordered.');
    }

    public function agendaVersions(Meeting $meeting): JsonResponse
    {
        return successResponse($this->content->getAgendaVersions($meeting)->map(fn (MeetingAgendaVersion $version) => [
            'version' => $version->version,
            'items' => $version->items,
            'total_minutes' => $version->total_minutes,
            'summary' => $version->summary,
            'note' => $version->note,
            'createdBy' => $version->createdBy ? new CreatedOrUpdatedByResource($version->createdBy) : null,
            'created_at' => $version->created_at,
            'is_current' => $version->version === $meeting->agenda_version,
        ])->values());
    }

    public function restoreAgendaVersion(Meeting $meeting, int $version): JsonResponse
    {
        return successResponse(new MeetingResource($this->content->restoreAgendaVersion($meeting, $version)), "Version {$version} restored as the current agenda.");
    }

    public function carryForwardCandidates(Meeting $meeting): JsonResponse
    {
        return successResponse($this->service->carryForwardCandidates($meeting));
    }

    public function carryForward(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate(['item_ids' => 'required|array|min:1|max:100', 'item_ids.*' => 'integer']);
        $result = $this->service->carryForward($meeting, $data['item_ids']);
        $message = $result['carried'] === 1 ? '1 action item carried forward.' : "{$result['carried']} action items carried forward.";

        return successResponse([
            'meeting' => new MeetingResource($result['meeting']),
            'carried' => $result['carried'],
            'skipped' => $result['skipped'],
        ], $message);
    }
}
