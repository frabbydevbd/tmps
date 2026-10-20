<?php

namespace App\Http\Controllers\v1\MyWork;

use App\Http\Controllers\Controller;
use App\Http\Requests\MyWork\MyWorkRequest;
use App\Http\Resources\Meeting\MeetingResource;
use App\Http\Resources\Meeting\MyActionItemResource;
use App\Services\Meeting\MeetingService;
use App\Services\MyWork\MyWorkService;
use Illuminate\Http\JsonResponse;

class MyWorkController extends Controller
{
    public function __construct(protected MyWorkService $service) {}

    public function overview(MyWorkRequest $request): JsonResponse
    {
        return successResponse($this->service->getOverview($request->validated()));
    }

    public function tasks(MyWorkRequest $request): JsonResponse
    {
        return successResponse($this->service->getTasks($request->validated()));
    }

    public function timesheet(MyWorkRequest $request): JsonResponse
    {
        return successResponse($this->service->getTimesheet($request->validated()));
    }

    public function history(MyWorkRequest $request): JsonResponse
    {
        return successResponse($this->service->getHistory($request->validated()));
    }

    public function meetings(MyWorkRequest $request, MeetingService $meetings): JsonResponse
    {
        $record = $meetings->getMyMeetingRecord($request->validated());

        return successResponse([
            'window' => $record['window'],
            'totals' => $record['totals'],
            'upcoming' => MeetingResource::collection($record['upcoming']),
            'past' => MeetingResource::collection($record['past']),
            'action_items' => MyActionItemResource::collection($record['action_items']),
        ]);
    }
}
