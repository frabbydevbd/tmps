<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingParticipant;
use App\Models\Meeting\MeetingSeries;
use App\Models\User;
use App\Notifications\Meeting\MeetingNotification;
use App\Notifications\Meeting\MeetingRequestNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Meetings that start as requests. Nothing is put on calendars and no video
 * call is made until a request is confirmed, so unanswered or declined
 * meetings leave nothing behind.
 *
 * - With one other person (confirmation "auto"), their accepting confirms the
 *   meeting and declining closes the request.
 * - With more people ("organizer"), the organizer sees who accepted and
 *   decides when to confirm, optionally dropping those who declined.
 *
 * A recurring request is answered and confirmed once for the whole series.
 * A request still open when it is due to start closes itself.
 */
final class MeetingRequestService
{
    public function __construct(private readonly MeetingService $meetings) {}

    /**
     * Tell the invited people they were asked.
     */
    public function announce(Meeting $meeting): void
    {
        $others = $this->otherEmployeeIds($meeting);
        $this->tell($meeting, $others, MeetingRequestNotification::REQUESTED, auth('api')->user(), ['mode' => $meeting->confirmation]);
        $this->meetings->notify($meeting, $others, MeetingNotification::REQUESTED, isSeries: (bool) $meeting->series_id);
    }

    /**
     * After someone answered: confirm or close a one-to-one request, or keep
     * the organizer informed and tell them once everyone has answered.
     */
    public function afterAnswer(Meeting $meeting, int $employeeId, string $response, ?string $note): void
    {
        $responder = auth('api')->user();
        $name = Employee::withoutGlobalScopes()->whereKey($employeeId)->value('name') ?? 'Someone';

        if ($meeting->confirmation === Meeting::CONFIRM_AUTO && $response === MeetingParticipant::RSVP_ACCEPTED) {
            $this->confirm($meeting, [], $responder, auto: true);

            return;
        }
        if ($meeting->confirmation === Meeting::CONFIRM_AUTO && $response === MeetingParticipant::RSVP_DECLINED) {
            $this->close($meeting, "{$name} declined".($note ? ": {$note}" : '.'), $responder, 'request_declined');

            return;
        }

        $summary = $this->summary($meeting);
        $this->tell($meeting, [$meeting->organizer_id], MeetingRequestNotification::ANSWERED, $responder, ['response' => $response, 'note' => $note, 'by' => $name, 'counts' => $summary['counts']]);

        if ($summary['all_answered'] && ! $meeting->request_answered_at) {
            $this->targets($meeting)->each(fn (Meeting $target) => $target->forceFill(['request_answered_at' => now()])->saveQuietly());
            $this->tell($meeting, [$meeting->organizer_id], MeetingRequestNotification::ALL_ANSWERED, null, ['counts' => $summary['counts']]);
        }
    }

    /**
     * After the organizer changed a request: a new time asks everyone again;
     * newly added people are asked.
     *
     * @param  array<int, int>  $added
     */
    public function afterChange(Meeting $meeting, bool $rescheduled, array $added): void
    {
        if ($rescheduled) {
            DB::transaction(function () use ($meeting) {
                $meeting->participants()->where('employee_id', '!=', $meeting->organizer_id)
                    ->update(['rsvp' => MeetingParticipant::RSVP_INVITED, 'rsvp_note' => null, 'responded_at' => null]);
                $meeting->forceFill(['request_answered_at' => null])->saveQuietly();
            });
            $others = $this->otherEmployeeIds($meeting);
            $this->tell($meeting, $others, MeetingRequestNotification::REQUESTED, auth('api')->user(), ['mode' => $meeting->confirmation, 'retimed' => true]);
            $this->meetings->notify($meeting, $others, MeetingNotification::UPDATED, 'The time changed, so please answer again.');

            return;
        }

        $this->tell($meeting, $added, MeetingRequestNotification::REQUESTED, auth('api')->user(), ['mode' => $meeting->confirmation]);
        $this->meetings->notify($meeting, $added, MeetingNotification::REQUESTED);
    }

    /**
     * Confirm a request: it becomes a scheduled meeting, and its calendar
     * event and video call are created. People who declined can be left out.
     *
     * @param  array{drop_declined?: bool, note?: ?string}  $data
     */
    public function confirm(Meeting $meeting, array $data = [], ?User $actor = null, bool $auto = false): Meeting
    {
        $actor ??= auth('api')->user();
        if (! $auto && ! $meeting->isManageableBy($actor)) {
            throw new ApiException('Only the organizer, chair or a meeting admin can confirm this meeting.', 403);
        }
        if (! $meeting->isRequested()) {
            throw new ApiException('This meeting is not waiting for confirmation.', 422);
        }

        $dropped = [];
        DB::transaction(function () use ($meeting, $data, $actor, $auto, &$dropped) {
            $targets = $this->targets($meeting, lock: true);
            if (! empty($data['drop_declined'])) {
                $query = MeetingParticipant::whereIn('meeting_id', $targets->pluck('id'))
                    ->where('rsvp', MeetingParticipant::RSVP_DECLINED)
                    ->where('employee_id', '!=', $meeting->organizer_id);
                $dropped = (clone $query)->distinct()->pluck('employee_id')->all();
                $query->delete();
            }

            foreach ($targets as $target) {
                // Saving the status starts the calendar event and video call (MeetingObserver).
                $target->forceFill(['status' => Meeting::STATUS_SCHEDULED, 'confirmed_at' => now(), 'confirmed_by' => $actor?->id])->save();
            }
            if ($meeting->series_id) {
                MeetingSeries::whereKey($meeting->series_id)->update(['is_request' => false]);
            }

            $this->meetings->record($meeting, 'confirmed', array_filter([
                'confirmation' => ['to' => $auto ? 'accepted by the other person' : 'confirmed by the organizer'],
                'participants' => $dropped ? ['removed' => array_map(fn ($id) => ['id' => $id, 'name' => Employee::withoutGlobalScopes()->whereKey($id)->value('name')], $dropped)] : null,
            ]), $data['note'] ?? null);
        });

        $meeting->refresh();
        $everyone = $meeting->participants()->pluck('employee_id')->all();
        $this->tell($meeting, $everyone, MeetingRequestNotification::CONFIRMED, $actor, ['auto' => $auto, 'note' => $data['note'] ?? null]);
        $this->meetings->notify($meeting, $everyone, MeetingNotification::CONFIRMED, $data['note'] ?? null, isSeries: (bool) $meeting->series_id, actorEmployeeId: $actor?->employee_id);
        $this->tell($meeting, $dropped, MeetingRequestNotification::CLOSED, $actor, ['reason' => 'You declined, so you were left out of the confirmed meeting.']);

        return $this->meetings->showMeeting($meeting);
    }

    /**
     * Close a request (withdrawn, declined or not confirmed in time). It stays
     * in history; there was never a calendar event or call to remove.
     */
    public function close(Meeting $meeting, string $reason, ?User $actor = null, string $event = 'request_withdrawn'): Meeting
    {
        DB::transaction(function () use ($meeting, $reason, $event) {
            foreach ($this->targets($meeting, lock: true) as $target) {
                $target->forceFill(['status' => Meeting::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            }
            if ($meeting->series_id) {
                MeetingSeries::whereKey($meeting->series_id)->update(['is_request' => false, 'ended_at' => now()]);
            }
            $this->meetings->record($meeting, $event, null, $reason);
        });

        $this->tell($meeting, $meeting->participants()->pluck('employee_id')->all(), MeetingRequestNotification::CLOSED, $actor, ['reason' => $reason, 'event' => $event]);

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Close requests that reached their start unconfirmed, and remind
     * organizers a day before. Safe to run repeatedly.
     *
     * @return array{closed: int, reminded: int}
     */
    public function processDue(): array
    {
        $closed = 0;
        $reminded = 0;

        Meeting::where('status', Meeting::STATUS_REQUESTED)->where('starts_at', '<=', now())->orderBy('starts_at')->get()
            ->unique(fn (Meeting $meeting) => $meeting->series_id ? "series-{$meeting->series_id}" : $meeting->id)
            ->each(function (Meeting $meeting) use (&$closed) {
                $this->close($meeting, 'Not confirmed before it was due to start.', null, 'request_expired');
                $closed++;
            });

        Meeting::where('status', Meeting::STATUS_REQUESTED)->whereNull('request_reminded_at')
            ->whereBetween('starts_at', [now(), now()->addDay()])->get()
            ->each(function (Meeting $meeting) use (&$reminded) {
                $meeting->forceFill(['request_reminded_at' => now()])->saveQuietly();
                $this->tell($meeting, [$meeting->organizer_id], MeetingRequestNotification::UNCONFIRMED, null, ['counts' => $this->summary($meeting)['counts']]);
                $reminded++;
            });

        return ['closed' => $closed, 'reminded' => $reminded];
    }

    /**
     * Answers from everyone except the organizer.
     *
     * @return array{mode: ?string, counts: array<string, int>, total: int, all_answered: bool, accepted_names: array<int, string>, tentative_names: array<int, string>, declined: array<int, array{name: ?string, note: ?string}>, waiting_names: array<int, string>}
     */
    public function summary(Meeting $meeting): array
    {
        $rows = $meeting->relationLoaded('participants')
            ? $meeting->participants->loadMissing('employee:id,name')
            : $meeting->participants()->with('employee:id,name')->get();
        $others = $rows->where('employee_id', '!=', $meeting->organizer_id);
        $count = fn (string $rsvp) => $others->where('rsvp', $rsvp)->count();

        return [
            'mode' => $meeting->confirmation,
            'counts' => [
                'accepted' => $count(MeetingParticipant::RSVP_ACCEPTED),
                'tentative' => $count(MeetingParticipant::RSVP_TENTATIVE),
                'declined' => $count(MeetingParticipant::RSVP_DECLINED),
                'waiting' => $count(MeetingParticipant::RSVP_INVITED),
            ],
            'total' => $others->count(),
            'all_answered' => $others->isNotEmpty() && $count(MeetingParticipant::RSVP_INVITED) === 0,
            'accepted_names' => $others->where('rsvp', MeetingParticipant::RSVP_ACCEPTED)->pluck('employee.name')->values()->all(),
            'tentative_names' => $others->where('rsvp', MeetingParticipant::RSVP_TENTATIVE)->pluck('employee.name')->values()->all(),
            'declined' => $others->where('rsvp', MeetingParticipant::RSVP_DECLINED)->map(fn ($row) => ['name' => $row->employee?->name, 'note' => $row->rsvp_note])->values()->all(),
            'waiting_names' => $others->where('rsvp', MeetingParticipant::RSVP_INVITED)->pluck('employee.name')->values()->all(),
        ];
    }

    /**
     * Open requests for the user: those waiting for their answer, and those
     * they organize with how people answered. A series counts once.
     *
     * @return array{waiting_for_me: array<int, array<string, mixed>>, my_requests: array<int, array<string, mixed>>}
     */
    public function forUser(User $user): array
    {
        $employeeId = $user->employee_id;
        if (! $employeeId) {
            return ['waiting_for_me' => [], 'my_requests' => []];
        }

        $requests = Meeting::query()->accessible($user)->where('meetings.status', Meeting::STATUS_REQUESTED)
            ->where(fn ($q) => $q->where('meetings.organizer_id', $employeeId)
                ->orWhereHas('participants', fn ($p) => $p->where('employee_id', $employeeId)))
            ->with(['participants.employee:id,name', 'organizer:id,name'])
            ->orderBy('meetings.starts_at')
            ->get()
            ->unique(fn (Meeting $meeting) => $meeting->series_id ? "series-{$meeting->series_id}" : $meeting->id);

        $present = fn (Meeting $meeting) => [
            'id' => $meeting->id,
            'code' => $meeting->code,
            'title' => $meeting->title,
            'type' => $meeting->type,
            'starts_at' => $meeting->starts_at->toIso8601String(),
            'ends_at' => $meeting->ends_at->toIso8601String(),
            'timezone' => $meeting->timezone,
            'is_series' => (bool) $meeting->series_id,
            'organizer' => $meeting->organizer?->only(['id', 'name']),
            'my_rsvp' => $meeting->participants->firstWhere('employee_id', $employeeId)?->rsvp,
            'request' => $this->summary($meeting),
        ];

        return [
            'waiting_for_me' => $requests->filter(fn (Meeting $meeting) => $meeting->organizer_id !== $employeeId)->map($present)->values()->all(),
            'my_requests' => $requests->filter(fn (Meeting $meeting) => $meeting->organizer_id === $employeeId)->map($present)->values()->all(),
        ];
    }

    /**
     * The meetings a request covers: the open requests of its series, or itself.
     *
     * @return Collection<int, Meeting>
     */
    private function targets(Meeting $meeting, bool $lock = false): Collection
    {
        if (! $meeting->series_id) {
            return collect([$lock ? Meeting::lockForUpdate()->findOrFail($meeting->id) : $meeting]);
        }

        return Meeting::where('series_id', $meeting->series_id)->where('status', Meeting::STATUS_REQUESTED)
            ->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('starts_at')->get();
    }

    /**
     * @return array<int, int>
     */
    private function otherEmployeeIds(Meeting $meeting): array
    {
        return $meeting->participants()->where('employee_id', '!=', $meeting->organizer_id)->pluck('employee_id')->all();
    }

    /**
     * In-app notice to the people's user accounts, except the person acting and those who switched it off.
     *
     * @param  array<int, int>  $employeeIds
     * @param  array<string, mixed>  $details
     */
    private function tell(Meeting $meeting, array $employeeIds, string $kind, ?User $actor, array $details = []): void
    {
        if (! $employeeIds) {
            return;
        }
        $recipients = User::whereIn('employee_id', array_unique($employeeIds))->where('is_active', true)
            ->when($actor, fn ($q) => $q->where('id', '!=', $actor->id))
            ->get()
            ->reject(fn (User $user) => MeetingRequestNotification::isOff($user, $kind));

        foreach ($recipients as $user) {
            DB::afterCommit(fn () => $user->notify(new MeetingRequestNotification($meeting, $kind, $actor, $details)));
        }
    }
}
