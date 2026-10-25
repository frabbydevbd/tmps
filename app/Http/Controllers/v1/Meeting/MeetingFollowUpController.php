<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Services\Meeting\MeetingFollowUpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeetingFollowUpController extends Controller
{
    public function __construct(protected MeetingFollowUpService $service) {}

    public function defer(Request $request, Meeting $meeting, MeetingActionItem $actionItem): JsonResponse
    {
        $data = $request->validate([
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'reason' => 'required|string|max:500',
        ], ['reason.required' => 'Say why the action item is deferred.']);

        $meeting = $this->service->defer($meeting, $actionItem, $data['due_date'], trim($data['reason']));

        return successResponse(new MeetingResource($meeting), 'Action item deferred.');
    }

    public function feedback(Meeting $meeting): JsonResponse
    {
        return successResponse($this->service->feedback($meeting));
    }

    public function saveFeedback(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate([
            'rating' => 'required|integer|between:1,5',
            'clear_outcomes' => 'nullable|boolean',
            'comment' => 'nullable|string|max:1000',
        ]);

        return successResponse($this->service->saveFeedback($meeting, $data), 'Thanks for your feedback.');
    }
}
