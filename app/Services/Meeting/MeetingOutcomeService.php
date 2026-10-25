<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingDecision;
use App\Models\Meeting\MeetingRisk;
use App\Models\Task\Task;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Decisions and risks recorded in a meeting, each a record of its own. They
 * change only while the minutes are a draft, except a decision's progress,
 * which is followed up after the meeting.
 */
final class MeetingOutcomeService
{
    private const DECISION_FIELDS = ['statement', 'rationale', 'owner_id', 'agenda_item_id', 'decided_on', 'task_id'];

    private const RISK_FIELDS = ['kind', 'title', 'description', 'severity', 'owner_id', 'agenda_item_id'];

    public function __construct(private readonly MeetingService $meetings) {}

    /**
     * Decisions of every meeting the user can see, newest first.
     */
    public function getDecisionLog(array $data): LengthAwarePaginator
    {
        $decisions = MeetingDecision::query()
            ->whereHas('meeting', fn ($query) => $query->accessible()->where('meetings.status', '!=', Meeting::STATUS_CANCELLED))
            ->with(['meeting:id,code,title,starts_at,timezone,project_id', 'meeting.project:id,code,name', 'owner:id,name,code,image', 'task.status:id,name,color,category'])
            ->dataFilter($data)
            ->orderByDesc('decided_on')
            ->orderByDesc('id')
            ->paginate($data['paginate'] ?? config('app.paginate') ?? 25);
        $this->addTaskVisibility($decisions->getCollection());

        return $decisions;
    }

    public function storeDecision(Meeting $meeting, array $data): Meeting
    {
        $this->assertEditable($meeting);
        $data = $this->checked($meeting, $data);

        DB::transaction(function () use ($meeting, $data) {
            $decision = $meeting->decisions()->create([
                ...array_intersect_key($data, array_flip(self::DECISION_FIELDS)),
                'decided_on' => $data['decided_on'] ?? CarbonImmutable::instance($meeting->starts_at)->setTimezone($meeting->timezone)->toDateString(),
                'status' => 'agreed',
            ]);
            $this->meetings->record($meeting, 'decision_added', ['decision' => ['to' => $decision->statement]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function updateDecision(Meeting $meeting, MeetingDecision $decision, array $data): Meeting
    {
        $this->assertManageable($meeting);
        $content = array_intersect_key($data, array_flip(self::DECISION_FIELDS));
        if ($content) {
            MeetingMinutesService::assertEditable($meeting);
        }
        $data = $this->checked($meeting, $data);

        DB::transaction(function () use ($meeting, $decision, $data) {
            $before = $decision->status;
            $decision->fill(array_intersect_key($data, array_flip([...self::DECISION_FIELDS, 'status'])))->save();
            if ($decision->wasChanged('status')) {
                $this->meetings->record($meeting, 'decision_status_changed', ['decision' => [
                    'to' => $decision->statement,
                    'status' => ['from' => MeetingDecision::STATUSES[$before], 'to' => MeetingDecision::STATUSES[$decision->status]],
                ]]);
            } elseif ($decision->wasChanged()) {
                $this->meetings->record($meeting, 'decision_updated', ['decision' => ['to' => $decision->statement]]);
            }
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function destroyDecision(Meeting $meeting, MeetingDecision $decision): Meeting
    {
        $this->assertEditable($meeting);

        DB::transaction(function () use ($meeting, $decision) {
            $decision->delete();
            $this->meetings->record($meeting, 'decision_removed', ['decision' => ['from' => $decision->statement]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function storeRisk(Meeting $meeting, array $data): Meeting
    {
        $this->assertEditable($meeting);
        $data = $this->checked($meeting, $data);

        DB::transaction(function () use ($meeting, $data) {
            $risk = $meeting->risks()->create([...array_intersect_key($data, array_flip(self::RISK_FIELDS)), 'status' => 'open']);
            $this->meetings->record($meeting, 'risk_added', ['risk' => ['to' => $risk->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Content changes need draft minutes; following a risk up (its status) does not.
     */
    public function updateRisk(Meeting $meeting, MeetingRisk $risk, array $data): Meeting
    {
        $this->assertManageable($meeting);
        if (array_intersect_key($data, array_flip(self::RISK_FIELDS))) {
            MeetingMinutesService::assertEditable($meeting);
        }
        $data = $this->checked($meeting, $data);

        DB::transaction(function () use ($meeting, $risk, $data) {
            $before = $risk->status;
            $risk->fill(array_intersect_key($data, array_flip([...self::RISK_FIELDS, 'status'])));
            if ($risk->isDirty('status')) {
                $risk->resolved_at = $risk->status === 'resolved' ? now() : null;
            }
            $risk->save();
            if ($risk->wasChanged('status')) {
                $this->meetings->record($meeting, 'risk_status_changed', ['risk' => [
                    'to' => $risk->title,
                    'status' => ['from' => MeetingRisk::STATUSES[$before], 'to' => MeetingRisk::STATUSES[$risk->status]],
                ]]);
            } elseif ($risk->wasChanged()) {
                $this->meetings->record($meeting, 'risk_updated', ['risk' => ['to' => $risk->title]]);
            }
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function destroyRisk(Meeting $meeting, MeetingRisk $risk): Meeting
    {
        $this->assertEditable($meeting);

        DB::transaction(function () use ($meeting, $risk) {
            $risk->delete();
            $this->meetings->record($meeting, 'risk_removed', ['risk' => ['from' => $risk->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Mark which linked tasks the user may open; others show only their code.
     *
     * @param  Collection<int, MeetingDecision>  $decisions
     */
    public function addTaskVisibility($decisions): void
    {
        $taskIds = $decisions->pluck('task_id')->filter()->unique()->values()->all();
        $visible = $taskIds ? Task::accessible()->whereIn('tasks.id', $taskIds)->pluck('tasks.id')->all() : [];
        $decisions->each(fn (MeetingDecision $decision) => $decision->setAttribute('task_visible', in_array($decision->task_id, $visible, true)));
    }

    /**
     * The agenda item must be this meeting's, the owner assignable and a
     * linked task one the user can see.
     */
    private function checked(Meeting $meeting, array $data): array
    {
        foreach (['owner_id', 'agenda_item_id', 'task_id'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $data[$field] = (int) $data[$field];
            }
        }

        if (! empty($data['agenda_item_id']) && ! $meeting->agendaItems()->whereKey($data['agenda_item_id'])->exists()) {
            throw ValidationException::withMessages(['agenda_item_id' => 'The agenda item must belong to this meeting.']);
        }

        if (! empty($data['owner_id'])
            && ! $meeting->participants()->where('employee_id', $data['owner_id'])->exists()
            && ! Employee::query()->where('is_active', true)->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'The owner is inactive or outside your access.']);
        }

        if (! empty($data['task_id']) && ! Task::accessible()->whereKey($data['task_id'])->exists()) {
            throw ValidationException::withMessages(['task_id' => 'The selected task was not found.']);
        }

        return $data;
    }

    private function assertEditable(Meeting $meeting): void
    {
        $this->assertManageable($meeting);
        MeetingMinutesService::assertEditable($meeting);
    }

    private function assertManageable(Meeting $meeting): void
    {
        if (! $meeting->isManageableBy(auth('api')->user())) {
            throw new ApiException('Only the organizer, chair or a meeting admin can change this meeting.', 403);
        }
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
    }
}
