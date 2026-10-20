<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingMinutes;
use App\Models\Meeting\MeetingMinuteVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The meeting's official record: the notes (summary), what was said per
 * agenda item, decisions, risks, action items and attendance.
 *
 * Draft → in review (submitted, frozen as a numbered version) → approved by
 * the organizer or chair, or returned to draft with a note. Approved
 * minutes are changed only by revising them, which starts a new draft and
 * keeps every approved version. While minutes are in review or approved,
 * their content cannot change.
 */
final class MeetingMinutesService
{
    public function __construct(private readonly MeetingService $meetings) {}

    /**
     * @return array<string, mixed>
     */
    public function getMinutes(Meeting $meeting): array
    {
        $minutes = $meeting->minutes()->with('submittedBy:id,name,image,email')->first();
        $versions = $minutes ? $minutes->versions()->with(['submittedBy:id,name,image,email', 'decidedBy:id,name,image,email'])->orderByDesc('version')->get() : collect();
        $user = auth('api')->user();
        $status = $minutes?->status ?? MeetingMinutes::STATUS_DRAFT;
        $manage = $meeting->isManageableBy($user) && ! $meeting->isCancelled();

        return [
            'status' => ['value' => $status, 'label' => MeetingMinutes::STATUSES[$status]],
            'current_version' => $minutes?->current_version ?? 0,
            'approved_version' => $minutes?->approved_version,
            'submitted_at' => $minutes?->submitted_at,
            'submittedBy' => $minutes?->submittedBy?->only(['id', 'name']),
            'lock_version' => $minutes?->lock_version ?? 0,
            'approvers' => collect([$meeting->loadMissing('organizer:id,name')->organizer?->name, $meeting->loadMissing('chair:id,name')->chair?->name])
                ->filter()->unique()->values()->all(),
            'abilities' => [
                'edit' => $manage && $status === MeetingMinutes::STATUS_DRAFT,
                'submit' => $manage && $status === MeetingMinutes::STATUS_DRAFT,
                'approve' => $status === MeetingMinutes::STATUS_IN_REVIEW && $this->canApprove($meeting, $minutes, $user),
                'return' => $status === MeetingMinutes::STATUS_IN_REVIEW && ($manage || $this->canApprove($meeting, $minutes, $user)),
                'revise' => $manage && $status === MeetingMinutes::STATUS_APPROVED,
            ],
            'versions' => $versions->map(fn (MeetingMinuteVersion $version) => [
                'version' => $version->version,
                'status' => $version->status,
                'submittedBy' => $version->submittedBy?->only(['id', 'name']),
                'submitted_at' => $version->submitted_at,
                'decidedBy' => $version->decidedBy?->only(['id', 'name']),
                'decided_at' => $version->decided_at,
                'note' => $version->note,
                'content' => $version->content,
            ])->values()->all(),
        ];
    }

    /**
     * Save the summary and per-item discussion of a draft.
     *
     * @param  array{notes?: ?string, discussion?: array<int|string, ?string>, lock_version: int}  $data
     */
    public function saveDraft(Meeting $meeting, array $data): array
    {
        $this->assertManageable($meeting);

        DB::transaction(function () use ($meeting, $data) {
            $minutes = $this->lockedMinutes($meeting);
            if ($minutes->lock_version !== (int) $data['lock_version']) {
                throw new ApiException('Someone else changed the minutes. Reload them and try again.', 409);
            }
            $this->assertDraft($minutes);

            if (array_key_exists('notes', $data) && $data['notes'] !== $meeting->notes) {
                Meeting::query()->whereKey($meeting->id)->update(['notes' => $data['notes']]);
            }
            $changed = 0;
            foreach ($data['discussion'] ?? [] as $agendaItemId => $text) {
                $changed += $meeting->agendaItems()->whereKey((int) $agendaItemId)->update(['discussion' => $text === '' ? null : $text]);
            }
            $minutes->forceFill(['lock_version' => $minutes->lock_version + 1])->save();
            $this->meetings->record($meeting, 'minutes_saved', $changed ? ['discussion' => ['to' => $changed]] : null);
        });

        return $this->getMinutes($meeting->refresh());
    }

    public function submit(Meeting $meeting, ?string $note): array
    {
        $this->assertManageable($meeting);
        if ($meeting->starts_at->isFuture()) {
            throw new ApiException('Minutes can be submitted once the meeting has started.', 422);
        }
        $this->assertActionsComplete($meeting);

        DB::transaction(function () use ($meeting, $note) {
            $minutes = $this->lockedMinutes($meeting);
            $this->assertDraft($minutes);
            $snapshot = $this->snapshot($meeting);
            if (blank($snapshot['summary']) && ! $snapshot['decisions'] && ! collect($snapshot['agenda'])->pluck('discussion')->filter()->count()) {
                throw new ApiException('Write a summary, discussion notes or a decision before submitting the minutes.', 422);
            }

            $version = $minutes->current_version + 1;
            $minutes->versions()->create([
                'version' => $version,
                'status' => MeetingMinuteVersion::STATUS_IN_REVIEW,
                'content' => $snapshot,
                'submitted_by' => auth('api')->id(),
                'submitted_at' => now(),
                'note' => $note,
            ]);
            $minutes->forceFill([
                'status' => MeetingMinutes::STATUS_IN_REVIEW,
                'current_version' => $version,
                'submitted_at' => now(),
                'submitted_by' => auth('api')->id(),
                'lock_version' => $minutes->lock_version + 1,
            ])->save();
            $this->meetings->record($meeting, 'minutes_submitted', ['minutes' => ['to' => "Version {$version}"]], $note);
        });

        return $this->getMinutes($meeting->refresh());
    }

    public function approve(Meeting $meeting): array
    {
        $user = auth('api')->user();
        $this->assertActionsComplete($meeting);

        DB::transaction(function () use ($meeting, $user) {
            $minutes = $this->lockedMinutes($meeting);
            if ($minutes->status !== MeetingMinutes::STATUS_IN_REVIEW) {
                throw new ApiException('These minutes are not waiting for approval.', 422);
            }
            if (! $this->canApprove($meeting, $minutes, $user)) {
                throw new ApiException('The organizer or chair approves the minutes, and not the person who submitted them.', 403);
            }

            $minutes->versions()->where('version', $minutes->current_version)->update([
                'status' => MeetingMinuteVersion::STATUS_APPROVED,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);
            $minutes->forceFill([
                'status' => MeetingMinutes::STATUS_APPROVED,
                'approved_version' => $minutes->current_version,
                'lock_version' => $minutes->lock_version + 1,
            ])->save();
            $this->meetings->record($meeting, 'minutes_approved', ['minutes' => ['to' => "Version {$minutes->current_version}"]]);
        });

        return $this->getMinutes($meeting->refresh());
    }

    /**
     * Send minutes in review back to draft with what to change.
     */
    public function returnToDraft(Meeting $meeting, string $note): array
    {
        $user = auth('api')->user();

        DB::transaction(function () use ($meeting, $user, $note) {
            $minutes = $this->lockedMinutes($meeting);
            if ($minutes->status !== MeetingMinutes::STATUS_IN_REVIEW) {
                throw new ApiException('These minutes are not in review.', 422);
            }
            if (! $meeting->isManageableBy($user) && ! $this->canApprove($meeting, $minutes, $user)) {
                throw new ApiException('Only the organizer, chair or a meeting admin can return the minutes.', 403);
            }

            $minutes->versions()->where('version', $minutes->current_version)->update([
                'status' => MeetingMinuteVersion::STATUS_RETURNED,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'note' => $note,
            ]);
            $minutes->forceFill(['status' => MeetingMinutes::STATUS_DRAFT, 'lock_version' => $minutes->lock_version + 1])->save();
            $this->meetings->record($meeting, 'minutes_returned', ['minutes' => ['to' => "Version {$minutes->current_version}"]], $note);
        });

        return $this->getMinutes($meeting->refresh());
    }

    /**
     * Reopen approved minutes as a new draft. The approved version is kept.
     */
    public function revise(Meeting $meeting, string $reason): array
    {
        $this->assertManageable($meeting);

        DB::transaction(function () use ($meeting, $reason) {
            $minutes = $this->lockedMinutes($meeting);
            if ($minutes->status !== MeetingMinutes::STATUS_APPROVED) {
                throw new ApiException('Only approved minutes are revised.', 422);
            }
            $minutes->forceFill(['status' => MeetingMinutes::STATUS_DRAFT, 'lock_version' => $minutes->lock_version + 1])->save();
            $this->meetings->record($meeting, 'minutes_revised', ['minutes' => ['from' => "Version {$minutes->approved_version}"]], $reason);
        });

        return $this->getMinutes($meeting->refresh());
    }

    /**
     * Refuse changes to minutes content while the minutes are in review or approved.
     */
    public static function assertEditable(Meeting $meeting): void
    {
        $status = $meeting->minutesStatus();
        if ($status !== MeetingMinutes::STATUS_DRAFT) {
            throw new ApiException($status === MeetingMinutes::STATUS_APPROVED
                ? 'The minutes are approved. Revise them to make changes.'
                : 'The minutes are in review. Return them to draft to make changes.', 422);
        }
    }

    /**
     * Everything the minutes record, as plain data with names as they are now.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Meeting $meeting): array
    {
        $meeting->load([
            'participants.employee:id,name',
            'agendaItems.owner:id,name',
            'decisions.owner:id,name',
            'decisions.agendaItem:id,title',
            'risks.owner:id,name',
            'actionItems.assignee:id,name',
            'actionItems.task:id,code',
        ]);
        $person = fn ($employee) => $employee ? ['id' => $employee->id, 'name' => $employee->name] : null;

        return [
            'meeting' => [
                'code' => $meeting->code,
                'title' => $meeting->title,
                'starts_at' => $meeting->starts_at->toIso8601String(),
                'timezone' => $meeting->timezone,
                'date' => CarbonImmutable::instance($meeting->starts_at)->setTimezone($meeting->timezone)->toDateString(),
            ],
            'attendance' => $meeting->participants->map(fn ($row) => [
                'name' => $row->employee?->name,
                'is_required' => $row->is_required,
                'attendance' => $row->attendance,
            ])->values()->all(),
            'summary' => $meeting->notes,
            'agenda' => $meeting->agendaItems->map(fn ($item) => [
                'title' => $item->title,
                'owner' => $person($item->owner),
                'discussion' => $item->discussion,
            ])->values()->all(),
            'decisions' => $meeting->decisions->map(fn ($decision) => [
                'statement' => $decision->statement,
                'rationale' => $decision->rationale,
                'owner' => $person($decision->owner),
                'decided_on' => $decision->decided_on?->toDateString(),
                'status' => $decision->status,
                'agenda_item' => $decision->agendaItem?->title,
            ])->values()->all(),
            'risks' => $meeting->risks->map(fn ($risk) => [
                'kind' => $risk->kind,
                'title' => $risk->title,
                'severity' => $risk->severity,
                'owner' => $person($risk->owner),
                'status' => $risk->status,
            ])->values()->all(),
            'action_items' => $meeting->actionItems->map(fn ($item) => [
                'title' => $item->title,
                'assignee' => $person($item->assignee),
                'due_date' => $item->due_date?->toDateString(),
                'task_code' => $item->task?->code,
            ])->values()->all(),
        ];
    }

    /**
     * Approvers are the organizer and the chair. Whoever submitted may not
     * approve, unless they are the only approver.
     */
    private function canApprove(Meeting $meeting, ?MeetingMinutes $minutes, User $user): bool
    {
        $approvers = array_values(array_unique(array_filter([$meeting->organizer_id, $meeting->chair_id])));
        if (! $user->employee_id || ! in_array($user->employee_id, $approvers, true) || $meeting->isCancelled()) {
            return false;
        }

        return count($approvers) === 1 || $minutes?->submitted_by !== $user->id;
    }

    /**
     * When configured, every action item needs an owner and a due date.
     */
    private function assertActionsComplete(Meeting $meeting): void
    {
        if (! config('meetings.minutes.require_action_owners')) {
            return;
        }

        $missing = $meeting->actionItems()->where(fn ($query) => $query->whereNull('assignee_id')->orWhereNull('due_date'))->pluck('title');
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['action_items' => 'Give every action item an owner and a due date first: '.$missing->implode(', ').'.']);
        }
    }

    private function lockedMinutes(Meeting $meeting): MeetingMinutes
    {
        $meeting->minutes()->firstOrCreate([], ['status' => MeetingMinutes::STATUS_DRAFT]);

        return MeetingMinutes::query()->where('meeting_id', $meeting->id)->lockForUpdate()->firstOrFail();
    }

    private function assertDraft(MeetingMinutes $minutes): void
    {
        if (! $minutes->isDraft()) {
            throw new ApiException('These minutes are '.strtolower(MeetingMinutes::STATUSES[$minutes->status]).' and cannot change now.', 422);
        }
    }

    private function assertManageable(Meeting $meeting): void
    {
        if (! $meeting->isManageableBy(auth('api')->user())) {
            throw new ApiException('Only the organizer, chair or a meeting admin can change the minutes.', 403);
        }
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
    }
}
