<?php

namespace App\Http\Controllers\v1\TimeTracking;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimeTracking\TimeEntryRequest;
use App\Http\Resources\TimeTracking\TimeEntryResource;
use App\Models\TimeTracking\TimeEntry;
use App\Services\TimeTracking\TimeEntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TimeEntryController extends Controller
{
    public function __construct(protected TimeEntryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $this->service->getAllTimeEntry($request->all());

        return TimeEntryResource::collection($data);
    }

    public function store(TimeEntryRequest $request): JsonResponse
    {
        $data = $this->service->storeTimeEntry($request->validated());

        return successResponse(new TimeEntryResource($data), 'Time logged.', 201);
    }

    public function show(TimeEntry $timeEntry): JsonResponse
    {
        $data = $this->service->showTimeEntry($timeEntry);

        return successResponse(new TimeEntryResource($data));
    }

    public function update(TimeEntryRequest $request, TimeEntry $timeEntry): JsonResponse
    {
        $data = $this->service->updateTimeEntry($request->validated(), $timeEntry);

        return successResponse(new TimeEntryResource($data), 'Time entry updated.');
    }

    public function destroy(TimeEntry $timeEntry): JsonResponse
    {
        $this->service->destroyTimeEntry($timeEntry);

        return successResponse(null, 'Time entry deleted.');
    }
}
