<?php

namespace App\Http\Controllers\v1\Meeting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\MeetingAgendaRequest;
use App\Http\Requests\Meeting\MeetingAttendanceRequest;
use App\Http\Requests\Meeting\MeetingAvailabilityRequest;
use App\Http\Requests\Meeting\MeetingCancelRequest;
use App\Http\Requests\Meeting\MeetingConflictRequest;
use App\Http\Requests\Meeting\MeetingRequest;
use App\Http\Requests\Meeting\MeetingRsvpRequest;
use App\Http\Resources\Meeting\MeetingActivityResource;
use App\Http\Resources\Meeting\MeetingResource;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Services\Meeting\Calendar\GoogleCalendarClient;
use App\Services\Meeting\Conference\ConferenceManager;
use App\Services\Meeting\MeetingContentService;
use App\Services\Meeting\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class MeetingController extends Controller
{
    public function __construct(protected MeetingService $service, protected MeetingContentService $content) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $data = $this->service->getAllMeeting($request->all());

        return MeetingResource::collection($data);
    }

    public function summary(Request $request): JsonResponse
    {
        return successResponse($this->service->getSummary($request->only('timezone')));
    }

    public function store(MeetingRequest $request): JsonResponse
    {
        ['meeting' => $meeting, 'conflicts' => $conflicts] = $this->service->storeMeeting($request->validated());

        return successResponse($this->withConflicts($request, $meeting, $conflicts), 'Meeting scheduled.', 201);
    }

    public function show(Meeting $meeting): JsonResponse
    {
        return successResponse(new MeetingResource($this->service->showMeeting($meeting)));
    }

    public function update(MeetingRequest $request, Meeting $meeting): JsonResponse
    {
        ['meeting' => $meeting, 'conflicts' => $conflicts] = $this->service->updateMeeting($request->validated(), $meeting);

        return successResponse($this->withConflicts($request, $meeting, $conflicts), 'Meeting updated.');
    }

    public function cancel(MeetingCancelRequest $request, Meeting $meeting): JsonResponse
    {
        $data = $this->service->cancelMeeting($meeting, $request->validated());

        return successResponse(new MeetingResource($data), 'Meeting cancelled.');
    }

    /**
     * What the meeting form starts from: the signed-in person, who organizes
     * and hosts by default, the video call providers that are set up, and
     * whether saved meetings go in people's Google Calendars.
     */
    public function formContext(Request $request, ConferenceManager $conferences, GoogleCalendarClient $calendar): JsonResponse
    {
        $employee = $request->user()->employee_id
            ? Employee::withoutGlobalScopes()->find($request->user()->employee_id, ['id', 'name', 'code', 'image'])
            : null;

        return successResponse([
            'me' => $employee ? [
                'id' => $employee->id,
                'name' => $employee->name,
                'code' => $employee->code,
                'image' => $employee->image ? asset($employee->image) : null,
            ] : null,
            'conference_providers' => $conferences->options(),
            'google_calendar' => $calendar->syncsMeetings(),
        ]);
    }

    /**
     * Video call providers and whether each is set up, for the meeting form.
     */
    public function conferenceProviders(ConferenceManager $conferences): JsonResponse
    {
        return successResponse($conferences->options());
    }

    public function syncConference(Meeting $meeting): JsonResponse
    {
        $data = $this->service->syncConference($meeting);

        return successResponse(new MeetingResource($data), $data->conference_status === Meeting::CONFERENCE_FAILED
            ? 'The video call could not be updated.'
            : 'Video call updated.');
    }

    public function syncCalendar(Meeting $meeting): JsonResponse
    {
        $data = $this->service->syncCalendar($meeting);

        return successResponse(new MeetingResource($data), $data->calendar_status === Meeting::CALENDAR_FAILED
            ? 'The Google Calendar event could not be updated.'
            : 'Google Calendar updated.');
    }

    public function conflicts(MeetingConflictRequest $request): JsonResponse
    {
        return successResponse($this->service->previewConflicts($request->validated()));
    }

    public function availability(MeetingAvailabilityRequest $request): JsonResponse
    {
        return successResponse($this->service->availability($request->validated()));
    }

    public function rsvp(MeetingRsvpRequest $request, Meeting $meeting): JsonResponse
    {
        $data = $this->service->respond($meeting, $request->validated());

        return successResponse(new MeetingResource($data), 'Response saved.');
    }

    public function attendance(MeetingAttendanceRequest $request, Meeting $meeting): JsonResponse
    {
        $data = $this->service->recordAttendance($meeting, $request->validated());

        return successResponse(new MeetingResource($data), 'Attendance saved.');
    }

    public function agenda(MeetingAgendaRequest $request, Meeting $meeting): JsonResponse
    {
        $validated = $request->validated();
        $data = $this->content->saveAgenda($meeting, $validated['items'], $validated['base_version'] ?? null, $validated['note'] ?? null);

        return successResponse(new MeetingResource($data), 'Agenda saved.');
    }

    public function activities(Request $request, Meeting $meeting): ResourceCollection|JsonResponse
    {
        $data = $this->service->getMeetingActivities($meeting, $request->all());

        return MeetingActivityResource::collection($data);
    }

    /**
     * The meeting plus any overlaps found for its people (saved anyway under the "warn" policy).
     *
     * @param  array<int, array<string, mixed>>  $conflicts
     * @return array<string, mixed>
     */
    private function withConflicts(Request $request, Meeting $meeting, array $conflicts): array
    {
        return [...(new MeetingResource($meeting))->resolve($request), 'conflicts' => $conflicts];
    }
}
