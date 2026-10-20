<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\MeetingActionItemRequest;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Services\Meeting\MeetingContentService;
use Illuminate\Http\JsonResponse;

/**
 * Every action returns the whole meeting so the page stays in step.
 */
class MeetingActionItemController extends Controller
{
    public function __construct(protected MeetingContentService $service) {}

    public function store(MeetingActionItemRequest $request, Meeting $meeting): JsonResponse
    {
        $data = $this->service->storeActionItem($meeting, $request->validated());

        return successResponse(new MeetingResource($data), 'Action item added.', 201);
    }

    public function update(MeetingActionItemRequest $request, Meeting $meeting, MeetingActionItem $actionItem): JsonResponse
    {
        $data = $this->service->updateActionItem($meeting, $actionItem, $request->validated());

        return successResponse(new MeetingResource($data), 'Action item updated.');
    }

    public function destroy(Meeting $meeting, MeetingActionItem $actionItem): JsonResponse
    {
        $data = $this->service->destroyActionItem($meeting, $actionItem);

        return successResponse(new MeetingResource($data), 'Action item removed.');
    }

    public function convert(MeetingActionItemRequest $request, Meeting $meeting, MeetingActionItem $actionItem): JsonResponse
    {
        $data = $this->service->convertActionItem($meeting, $actionItem, $request->validated());

        return successResponse(new MeetingResource($data), 'Task created from the action item.');
    }

    public function convertAll(MeetingActionItemRequest $request, Meeting $meeting): JsonResponse
    {
        ['meeting' => $data, 'converted' => $converted, 'failed' => $failed] = $this->service->convertAllActionItems(
            $meeting,
            array_intersect_key($request->validated(), ['project_id' => true]),
        );
        $message = $failed
            ? "{$converted} task(s) created; ".count($failed).' action item(s) could not be converted.'
            : "{$converted} task(s) created from the action items.";

        return successResponse(['meeting' => new MeetingResource($data), 'converted' => $converted, 'failed' => $failed], $message);
    }
}
