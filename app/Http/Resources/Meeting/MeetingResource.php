<?php

namespace App\Http\Resources\Meeting;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingDecision;
use App\Models\Meeting\MeetingRisk;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Services\Meeting\MeetingRequestService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeetingResource extends JsonResource
{
    /**
     * Transform the resource into an array. Times are UTC ISO strings; the
     * client shows them in the meeting's timezone.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn ($employee) => $employee ? [
            'id' => $employee->id,
            'name' => $employee->name,
            'code' => $employee->code,
            'image' => $employee->image ? asset($employee->image) : null,
        ] : null;
        $employeeId = $request->user()?->employee_id;
        $agendaMinutes = $this->relationLoaded('agendaItems') ? (int) $this->agendaItems->sum('duration_minutes') : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'type' => ['value' => $this->type, 'label' => Meeting::TYPES[$this->type] ?? $this->type],
            'purpose' => $this->purpose,
            'objectives' => $this->objectives,
            'pre_reading' => $this->pre_reading,
            'notes' => $this->notes,
            'company_id' => $this->company_id,
            'organizer_id' => $this->organizer_id,
            'chair_id' => $this->chair_id,
            'project_id' => $this->project_id,
            'organizer' => $this->whenLoaded('organizer', fn () => $person($this->organizer)),
            'chair' => $this->whenLoaded('chair', fn () => $person($this->chair)),
            'project' => $this->whenLoaded('project', fn () => $this->project ? ['id' => $this->project->id, 'code' => $this->project->code, 'name' => $this->project->name] : null),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'timezone' => $this->timezone,
            'duration_minutes' => $this->resource->durationMinutes(),
            'location' => $this->location,
            'online_url' => $this->online_url,
            'conference_provider' => $this->conference_provider,
            'conference' => $this->when(
                $this->conference_provider !== null || $this->conference_external_provider !== null,
                fn () => [
                    'provider' => $this->conference_provider ?? $this->conference_external_provider,
                    'label' => match ($this->conference_provider ?? $this->conference_external_provider) {
                        'zoom' => 'Zoom',
                        'google_meet' => 'Google Meet',
                        default => null,
                    },
                    'status' => $this->conference_status ?? Meeting::CONFERENCE_PENDING,
                    'error' => $this->conference_error,
                    'passcode' => $this->conference_passcode,
                    'synced_at' => $this->conference_synced_at,
                    // The host link starts the call as its host, so only the people who run the meeting get it.
                    'host_url' => $request->user() && $this->resource->isHostedBy($request->user()) ? $this->conference_host_url : null,
                ],
            ),
            // The meeting's own Google Calendar event; Google Meet calls are one already.
            'calendar' => $this->when(
                $this->calendar_status !== null || $this->calendar_event_id !== null,
                fn () => [
                    'status' => $this->calendar_status ?? Meeting::CALENDAR_SYNCED,
                    'error' => $this->calendar_error,
                    'url' => $this->calendar_event_url,
                    'synced_at' => $this->calendar_synced_at,
                ],
            ),
            'visibility' => ['value' => $this->visibility, 'label' => Meeting::VISIBILITIES[$this->visibility] ?? $this->visibility],
            'status' => $this->status,
            'request' => $this->when($this->confirmation !== null, fn () => [
                'mode' => $this->confirmation,
                'requested_at' => $this->requested_at,
                'confirmed_at' => $this->confirmed_at,
                'confirmed_by' => $this->confirmed_by ? User::whereKey($this->confirmed_by)->value('name') : null,
                ...($this->resource->isRequested() && $this->resource->relationLoaded('participants')
                    ? app(MeetingRequestService::class)->summary($this->resource)
                    : []),
            ]),
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
            'series_id' => $this->series_id,
            'occurrence_date' => $this->occurrence_date?->toDateString(),
            'is_exception' => $this->is_exception,
            'series' => $this->whenLoaded('series', fn () => $this->series ? [
                'id' => $this->series->id,
                ...$this->series->rule(),
                'ended' => $this->series->ended_at !== null,
            ] : null),
            'participants' => $this->whenLoaded('participants', fn () => $this->participants
                ->sortBy(fn ($participant) => [$participant->employee_id === $this->organizer_id ? 0 : 1, $participant->is_required ? 0 : 1, $participant->employee?->name])
                ->values()
                ->map(fn ($participant) => [
                    'employee' => $person($participant->employee),
                    'is_required' => $participant->is_required,
                    'rsvp' => $participant->rsvp,
                    'rsvp_note' => $participant->rsvp_note,
                    'responded_at' => $participant->responded_at,
                    'attendance' => $participant->attendance,
                ])),
            'rsvp_counts' => $this->whenLoaded('participants', fn () => $this->participants->countBy('rsvp')),
            'my_rsvp' => $this->whenLoaded('participants', fn () => $this->participants->firstWhere('employee_id', $employeeId)?->rsvp),
            'my_attendance' => $this->whenLoaded('participants', fn () => $this->participants->firstWhere('employee_id', $employeeId)?->attendance),
            'agenda_items_count' => $this->when(isset($this->agenda_items_count), $this->agenda_items_count),
            'action_items_count' => $this->when(isset($this->action_items_count), $this->action_items_count),
            'agenda' => $this->whenLoaded('agendaItems', fn () => $this->agendaItems->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'owner_id' => $item->owner_id,
                'owner' => $person($item->owner),
                'duration_minutes' => $item->duration_minutes,
                'discussion' => $item->discussion,
            ])),
            'agenda_minutes' => $this->when($agendaMinutes !== null, $agendaMinutes),
            'agenda_version' => $this->agenda_version,
            'minutes_status' => $this->whenLoaded('minutes', fn () => $this->resource->minutesStatus()),
            'decisions' => $this->whenLoaded('decisions', fn () => $this->decisions->map(fn ($decision) => [
                'id' => $decision->id,
                'statement' => $decision->statement,
                'rationale' => $decision->rationale,
                'owner_id' => $decision->owner_id,
                'owner' => $person($decision->owner),
                'agenda_item_id' => $decision->agenda_item_id,
                'decided_on' => $decision->decided_on?->toDateString(),
                'status' => ['value' => $decision->status, 'label' => MeetingDecision::STATUSES[$decision->status] ?? $decision->status],
                'task' => $decision->task ? [
                    'code' => $decision->task->code,
                    ...($decision->task_visible ? [
                        'id' => $decision->task->id,
                        'title' => $decision->task->title,
                        'status' => $decision->task->status ? ['name' => $decision->task->status->name, 'color' => $decision->task->status->color] : null,
                    ] : []),
                ] : null,
            ])->values()),
            'risks' => $this->whenLoaded('risks', fn () => $this->risks->map(fn ($risk) => [
                'id' => $risk->id,
                'kind' => ['value' => $risk->kind, 'label' => MeetingRisk::KINDS[$risk->kind] ?? $risk->kind],
                'title' => $risk->title,
                'description' => $risk->description,
                'severity' => ['value' => $risk->severity, 'label' => MeetingRisk::SEVERITIES[$risk->severity] ?? $risk->severity],
                'owner_id' => $risk->owner_id,
                'owner' => $person($risk->owner),
                'agenda_item_id' => $risk->agenda_item_id,
                'status' => ['value' => $risk->status, 'label' => MeetingRisk::STATUSES[$risk->status] ?? $risk->status],
                'resolved_at' => $risk->resolved_at,
            ])->values()),
            'preparation' => $this->whenLoaded('preparationItems', fn () => $this->preparationItems->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'owner_id' => $item->owner_id,
                'owner' => $person($item->owner),
                'is_required' => $item->is_required,
                'is_done' => $item->is_done,
                'done_at' => $item->done_at,
                'doneBy' => $item->doneBy ? new CreatedOrUpdatedByResource($item->doneBy) : null,
                // The owner may tick their own item even without running the meeting.
                'can_tick' => ($this->resource->abilities['manage'] ?? false)
                    || ($employeeId && $item->owner_id === $employeeId && ! $this->resource->isCancelled()),
            ])->values()),
            'readiness' => $this->when($this->resource->relationLoaded('preparationItems'), fn () => $this->resource->readiness),
            'carry_forward_count' => $this->when($this->resource->carryForwardCount !== null, fn () => $this->resource->carryForwardCount),
            'agenda_overrun_minutes' => $this->when($agendaMinutes !== null, fn () => max(0, $agendaMinutes - $this->resource->durationMinutes())),
            'action_items' => $this->whenLoaded('actionItems', fn () => $this->actionItems->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'assignee_id' => $item->assignee_id,
                'assignee' => $person($item->assignee),
                'due_date' => $item->due_date?->toDateString(),
                'effective_due_date' => $item->effectiveDueDate(),
                'converted_at' => $item->converted_at,
                'deferral_count' => $item->deferral_count,
                'deferrals' => $item->relationLoaded('deferrals') ? $item->deferrals->map(fn ($deferral) => [
                    'from_date' => $deferral->from_date?->toDateString(),
                    'to_date' => $deferral->to_date->toDateString(),
                    'reason' => $deferral->reason,
                    'by' => $deferral->user?->name,
                    'at' => $deferral->created_at,
                ])->values() : [],
                // The highest level sent for the current due date.
                'escalation' => $item->relationLoaded('escalations') ? $item->escalations
                    ->filter(fn ($row) => $row->due_date->toDateString() === $item->effectiveDueDate())
                    ->sortByDesc('level')->map(fn ($row) => ['level' => $row->level, 'days_overdue' => $row->days_overdue, 'at' => $row->created_at])
                    ->first() : null,
                'can_defer' => ! $this->resource->isCancelled()
                    && ! in_array($item->task?->status?->category, TaskStatus::CLOSED_CATEGORIES, true)
                    && (($this->resource->abilities['manage'] ?? false) || ($employeeId && $item->assignee_id === $employeeId)),
                'carried_from' => $item->relationLoaded('carriedFrom') && $item->carriedFrom?->meeting ? [
                    'meeting_id' => $item->carriedFrom->meeting->id,
                    'meeting_code' => $item->carriedFrom->meeting->code,
                    'starts_at' => $item->carriedFrom->meeting->starts_at->toIso8601String(),
                ] : null,
                'carried_to' => $item->relationLoaded('carriedTo') ? $item->carriedTo->map(fn ($copy) => [
                    'meeting_id' => $copy->meeting?->id,
                    'meeting_code' => $copy->meeting?->code,
                ])->values() : [],
                'task' => $item->task ? [
                    'id' => $item->task->id,
                    'code' => $item->task->code,
                    ...(in_array($item->task->id, $this->resource->visibleTaskIds ?? [], true) ? [
                        'title' => $item->task->title,
                        'status' => $item->task->status ? ['name' => $item->task->status->name, 'color' => $item->task->status->color, 'category' => $item->task->status->category] : null,
                        'can_view' => true,
                    ] : ['can_view' => false]),
                ] : null,
            ])),
            'abilities' => $this->when($this->resource->abilities !== null, fn () => $this->resource->abilities),
            'lock_version' => $this->lock_version,
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
