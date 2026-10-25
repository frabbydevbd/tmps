<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Models\Meeting\Meeting;
use App\Services\Meeting\MeetingMinutesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeetingMinutesController extends Controller
{
    public function __construct(protected MeetingMinutesService $service) {}

    public function show(Meeting $meeting): JsonResponse
    {
        return successResponse($this->service->getMinutes($meeting));
    }

    public function update(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate([
            'notes' => 'sometimes|nullable|string|max:50000',
            'discussion' => 'sometimes|array|max:50',
            'discussion.*' => 'nullable|string|max:20000',
            'lock_version' => 'required|integer|min:0',
        ]);

        return successResponse($this->service->saveDraft($meeting, $data), 'Minutes saved.');
    }

    public function submit(Request $request, Meeting $meeting): JsonResponse
    {
        $note = $request->validate(['note' => 'nullable|string|max:2000'])['note'] ?? null;

        return successResponse($this->service->submit($meeting, $note), 'Minutes sent for approval.');
    }

    public function approve(Meeting $meeting): JsonResponse
    {
        return successResponse($this->service->approve($meeting), 'Minutes approved.');
    }

    public function returnToDraft(Request $request, Meeting $meeting): JsonResponse
    {
        $note = $request->validate(['note' => 'required|string|max:2000'])['note'];

        return successResponse($this->service->returnToDraft($meeting, $note), 'Minutes sent back to draft.');
    }

    public function revise(Request $request, Meeting $meeting): JsonResponse
    {
        $reason = $request->validate(['reason' => 'required|string|max:2000'])['reason'];

        return successResponse($this->service->revise($meeting, $reason), 'A new draft of the minutes was started.');
    }
}
