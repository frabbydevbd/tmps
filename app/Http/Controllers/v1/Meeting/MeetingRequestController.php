<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Meeting\Meeting;
use App\Services\Meeting\MeetingRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeetingRequestController extends Controller
{
    public function __construct(protected MeetingRequestService $service) {}

    /**
     * Open requests waiting for the user's answer, and their own requests.
     */
    public function index(Request $request): JsonResponse
    {
        return successResponse($this->service->forUser($request->user('api')));
    }

    public function confirm(Request $request, Meeting $meeting): JsonResponse
    {
        $data = $request->validate([
            'drop_declined' => 'sometimes|boolean',
            'note' => 'nullable|string|max:1000',
        ]);

        return successResponse(new MeetingResource($this->service->confirm($meeting, $data)), 'Meeting confirmed. It is now on everyone\'s calendar.');
    }
}
