<?php

namespace App\Http\Controllers\v1\TimeTracking;

use App\Http\Controllers\Controller;
use App\Http\Resources\TimeTracking\TimeEntryResource;
use App\Models\TimeTracking\TimeTimer;
use App\Services\TimeTracking\TimerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimerController extends Controller
{
    public function __construct(protected TimerService $service) {}

    public function show(): JsonResponse
    {
        return successResponse($this->present($this->service->current()));
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'task_id' => 'required|integer',
            'description' => 'nullable|string|max:500',
            'is_billable' => 'sometimes|boolean',
        ]);

        return successResponse($this->present($this->service->start($data)), 'Timer started.');
    }

    public function pause(): JsonResponse
    {
        return successResponse($this->present($this->service->pause()), 'Timer paused.');
    }

    public function resume(): JsonResponse
    {
        return successResponse($this->present($this->service->resume()), 'Timer running.');
    }

    public function stop(Request $request): JsonResponse
    {
        $data = $request->validate([
            'timezone' => 'nullable|timezone:all',
            'description' => 'nullable|string|max:500',
            'is_billable' => 'sometimes|boolean',
        ]);
        $entry = $this->service->stop($data);

        return successResponse(
            ['entry' => $entry ? new TimeEntryResource($entry) : null],
            $entry ? 'Time logged.' : 'Less than a minute, so nothing was logged.',
        );
    }

    public function discard(): JsonResponse
    {
        $this->service->discard();

        return successResponse(null, 'Timer discarded.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function present(?TimeTimer $timer): ?array
    {
        return $timer ? [
            'task' => $timer->task?->only(['id', 'code', 'title']),
            'description' => $timer->description,
            'is_billable' => $timer->is_billable,
            'is_running' => $timer->isRunning(),
            'seconds' => $timer->seconds(),
            'started_at' => $timer->started_at,
            // Lets the client keep counting without asking the server every second.
            'running_since' => $timer->running_since,
            'elapsed_seconds' => $timer->elapsed_seconds,
        ] : null;
    }
}
