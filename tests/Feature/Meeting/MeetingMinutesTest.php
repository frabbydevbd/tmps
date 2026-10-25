<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingMinuteVersion;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->parse('2026-10-20 08:00:00'));
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    // The chair approves minutes the organizer writes.
    $this->chair = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->chairUser = createUser(['employee_id' => $this->chair->id]);
    minutesPermissions($this->chairUser, ['meeting.access', 'meeting.edit']);
    $this->guest = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->guestUser = createUser(['employee_id' => $this->guest->id]);
    minutesPermissions($this->guestUser, ['meeting.access']);

    $this->meetingId = $this->postJson(route('meeting.store'), [
        'title' => 'Release planning',
        'starts_at' => '2026-10-19 10:00',
        'ends_at' => '2026-10-19 11:00',
        'timezone' => 'UTC',
        'chair_id' => $this->chair->id,
        'participants' => [['employee_id' => $this->chair->id, 'is_required' => true], ['employee_id' => $this->guest->id, 'is_required' => false]],
    ])->assertCreated()->json('data.id');
    $this->putJson(route('meeting.agenda', $this->meetingId), ['items' => [['title' => 'Scope'], ['title' => 'Date']]])->assertOk();
});

function minutesPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function minutes(int $meetingId)
{
    return test()->getJson(route('meeting.minutes.show', $meetingId))->assertOk()->json('data');
}

function writeMinutes(int $meetingId, array $data)
{
    return test()->putJson(route('meeting.minutes.update', $meetingId), [...$data, 'lock_version' => minutes($meetingId)['lock_version']]);
}

/*
 * Decisions and risks
 */

test('decisions and risks are separate records tied to agenda items', function () {
    $agenda = $this->getJson(route('meeting.show', $this->meetingId))->json('data.agenda');
    $task = Task::factory()->createdBy($this->user)->create(['company_id' => $this->company->id, 'title' => 'Freeze scope']);

    $this->postJson(route('meeting.decision.store', $this->meetingId), [
        'statement' => 'Invoice export moves to the next release',
        'rationale' => 'Not enough time to test it',
        'owner_id' => $this->chair->id,
        'agenda_item_id' => $agenda[0]['id'],
        'task_id' => $task->id,
    ])->assertCreated()
        ->assertJsonPath('data.decisions.0.decided_on', '2026-10-19')
        ->assertJsonPath('data.decisions.0.status.value', 'agreed')
        ->assertJsonPath('data.decisions.0.task.title', 'Freeze scope');

    $this->postJson(route('meeting.risk.store', $this->meetingId), ['kind' => 'risk', 'title' => 'UAT may slip', 'severity' => 'high', 'owner_id' => $this->employee->id])
        ->assertCreated()
        ->assertJsonPath('data.risks.0.severity.label', 'High')
        ->assertJsonPath('data.risks.0.status.value', 'open');

    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'X', 'agenda_item_id' => 999999])->assertJsonValidationErrors('agenda_item_id');
    $this->postJson(route('meeting.risk.store', $this->meetingId), ['kind' => 'gossip', 'title' => 'X'])->assertJsonValidationErrors('kind');

    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Y', 'task_id' => 999999])->assertJsonValidationErrors('task_id');
});

test('the decision log lists decisions of visible meetings only', function () {
    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Ship on Friday'])->assertCreated();
    $hidden = Meeting::factory()->createdBy(createUser())->create(['company_id' => $this->company->id, 'visibility' => Meeting::VISIBILITY_CONFIDENTIAL]);
    $hidden->decisions()->create(['statement' => 'Secret merger', 'decided_on' => '2026-10-19', 'status' => 'agreed']);

    $this->getJson(route('meeting.decision.log'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.statement', 'Ship on Friday')
        ->assertJsonPath('data.0.meeting.id', $this->meetingId);

    $this->getJson(route('meeting.decision.log', ['search_data' => 'nothing']))->assertJsonCount(0, 'data');
});

/*
 * Minutes workflow
 */

test('minutes go from draft to review to approved and the approved version is frozen', function () {
    $agenda = $this->getJson(route('meeting.show', $this->meetingId))->json('data.agenda');
    writeMinutes($this->meetingId, [
        'notes' => 'Scope is frozen.',
        'discussion' => [$agenda[0]['id'] => 'Long debate about invoices.'],
    ])->assertOk()->assertJsonPath('data.status.value', 'draft');
    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Release on 1 Nov'])->assertCreated();

    $this->postJson(route('meeting.minutes.submit', $this->meetingId), ['note' => 'Please check the date'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'in_review')
        ->assertJsonPath('data.current_version', 1)
        ->assertJsonPath('data.abilities.approve', false);

    // Nothing in the record changes while it is in review.
    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Late addition'])->assertUnprocessable();
    $this->postJson(route('meeting.action-item.store', $this->meetingId), ['title' => 'Sneaky'])->assertUnprocessable();
    $this->putJson(route('meeting.agenda', $this->meetingId), ['items' => [['title' => 'Other']]])->assertUnprocessable();
    $this->putJson(route('meeting.update', $this->meetingId), ['notes' => 'Changed', 'lock_version' => Meeting::find($this->meetingId)->lock_version])->assertUnprocessable();

    // The submitter cannot approve; the chair can.
    $this->postJson(route('meeting.minutes.approve', $this->meetingId))->assertForbidden();
    Passport::actingAs($this->chairUser);
    $this->postJson(route('meeting.minutes.approve', $this->meetingId))
        ->assertOk()
        ->assertJsonPath('data.status.value', 'approved')
        ->assertJsonPath('data.approved_version', 1)
        ->assertJsonPath('data.versions.0.status', 'approved')
        ->assertJsonPath('data.versions.0.content.summary', 'Scope is frozen.')
        ->assertJsonPath('data.versions.0.content.agenda.0.discussion', 'Long debate about invoices.')
        ->assertJsonPath('data.versions.0.content.decisions.0.statement', 'Release on 1 Nov');

    $events = Meeting::find($this->meetingId)->activities()->pluck('event')->all();
    expect($events)->toContain('minutes_submitted', 'minutes_approved');
});

test('revising approved minutes starts a new draft and keeps the approved version', function () {
    writeMinutes($this->meetingId, ['notes' => 'First take.']);
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertOk();
    Passport::actingAs($this->chairUser);
    $this->postJson(route('meeting.minutes.approve', $this->meetingId))->assertOk();

    Passport::actingAs($this->user);
    $this->postJson(route('meeting.minutes.revise', $this->meetingId), [])->assertJsonValidationErrors('reason');
    $this->postJson(route('meeting.minutes.revise', $this->meetingId), ['reason' => 'Wrong release date'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'draft')
        ->assertJsonPath('data.approved_version', 1);

    writeMinutes($this->meetingId, ['notes' => 'Second take.'])->assertOk();
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertOk()->assertJsonPath('data.current_version', 2);

    $approved = MeetingMinuteVersion::where('version', 1)->first();
    expect($approved->status)->toBe('approved')->and($approved->content['summary'])->toBe('First take.');
});

test('a reviewer can send minutes back with a note', function () {
    writeMinutes($this->meetingId, ['notes' => 'Draft']);
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertOk();

    Passport::actingAs($this->chairUser);
    $this->postJson(route('meeting.minutes.return', $this->meetingId), [])->assertJsonValidationErrors('note');
    $this->postJson(route('meeting.minutes.return', $this->meetingId), ['note' => 'Add the risks'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'draft')
        ->assertJsonPath('data.versions.0.status', 'returned')
        ->assertJsonPath('data.versions.0.note', 'Add the risks');
});

test('submitting needs content, a started meeting and complete action items', function () {
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertUnprocessable();

    writeMinutes($this->meetingId, ['notes' => 'Summary']);
    $this->postJson(route('meeting.action-item.store', $this->meetingId), ['title' => 'Send the deck'])->assertSuccessful();
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertJsonValidationErrors('action_items');

    config(['meetings.minutes.require_action_owners' => false]);
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertOk();

    $future = $this->postJson(route('meeting.store'), ['title' => 'Later', 'starts_at' => '2026-10-30 10:00', 'ends_at' => '2026-10-30 11:00', 'timezone' => 'UTC', 'participants' => []])->json('data.id');
    $this->postJson(route('meeting.minutes.submit', $future))->assertUnprocessable();
});

test('saving a stale draft is refused and guests cannot edit minutes', function () {
    $lock = minutes($this->meetingId)['lock_version'];
    $this->putJson(route('meeting.minutes.update', $this->meetingId), ['notes' => 'A', 'lock_version' => $lock])->assertOk();
    $this->putJson(route('meeting.minutes.update', $this->meetingId), ['notes' => 'B', 'lock_version' => $lock])->assertStatus(409);

    Passport::actingAs($this->guestUser);
    expect(minutes($this->meetingId)['abilities'])->toBe(['edit' => false, 'submit' => false, 'approve' => false, 'return' => false, 'revise' => false]);
    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Mine'])->assertForbidden();
});

test('decision progress and risk status are followed up after approval', function () {
    $this->postJson(route('meeting.decision.store', $this->meetingId), ['statement' => 'Hire a tester'])->assertCreated();
    $this->postJson(route('meeting.risk.store', $this->meetingId), ['kind' => 'issue', 'title' => 'No tester'])->assertCreated();
    $meeting = Meeting::find($this->meetingId);
    $decision = $meeting->decisions()->first();
    $risk = $meeting->risks()->first();
    writeMinutes($this->meetingId, ['notes' => 'Done']);
    $this->postJson(route('meeting.minutes.submit', $this->meetingId))->assertOk();
    Passport::actingAs($this->chairUser);
    $this->postJson(route('meeting.minutes.approve', $this->meetingId))->assertOk();

    Passport::actingAs($this->user);
    $this->putJson(route('meeting.decision.update', [$this->meetingId, $decision->id]), ['statement' => 'Hire two'])->assertUnprocessable();
    $this->putJson(route('meeting.decision.update', [$this->meetingId, $decision->id]), ['status' => 'implemented'])
        ->assertOk()
        ->assertJsonPath('data.decisions.0.status.value', 'implemented');
    $this->putJson(route('meeting.risk.update', [$this->meetingId, $risk->id]), ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('data.risks.0.resolved_at', fn ($value) => $value !== null);

    expect($meeting->activities()->pluck('event')->all())->toContain('decision_status_changed', 'risk_status_changed');
});
