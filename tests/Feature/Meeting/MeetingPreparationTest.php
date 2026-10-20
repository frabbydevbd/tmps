<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingAgendaVersion;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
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

    $this->colleague = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->colleagueUser = createUser(['employee_id' => $this->colleague->id]);
    prepPermissions($this->colleagueUser, ['meeting.access']);

    $this->meetingId = $this->postJson(route('meeting.store'), [
        'title' => 'Sprint review',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'UTC',
        'participants' => [['employee_id' => $this->colleague->id, 'is_required' => true]],
    ])->assertCreated()->json('data.id');
});

function prepPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function saveAgenda(int $meetingId, array $items, array $extra = [])
{
    return test()->putJson(route('meeting.agenda', $meetingId), ['items' => $items, ...$extra]);
}

/*
 * Preparation checklist and readiness
 */

test('readiness lists each documented check and reaches ready when all pass', function () {
    $readiness = $this->getJson(route('meeting.show', $this->meetingId))->json('data.readiness');
    expect($readiness['level'])->toBe('in_progress')
        ->and(collect($readiness['checks'])->pluck('passed', 'code')->all())->toBe([
            'agenda_set' => false, 'agenda_owned' => false, 'agenda_fits' => true, 'objectives_set' => false, 'responses_in' => false,
        ]);

    $itemId = $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Share the demo build', 'owner_id' => $this->colleague->id])
        ->assertCreated()
        ->json('data.preparation.0.id');
    $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Book snacks', 'is_required' => false])->assertCreated();

    saveAgenda($this->meetingId, [['title' => 'Demo', 'owner_id' => $this->employee->id, 'duration_minutes' => 40]]);
    $this->putJson(route('meeting.update', $this->meetingId), ['objectives' => 'Agree the release scope', 'lock_version' => Meeting::find($this->meetingId)->lock_version])->assertOk();
    Passport::actingAs($this->colleagueUser);
    $this->postJson(route('meeting.rsvp', $this->meetingId), ['response' => 'accepted'])->assertOk();
    $this->putJson(route('meeting.prep.update', [$this->meetingId, $itemId]), ['is_done' => true])
        ->assertOk()
        ->assertJsonPath('data.readiness.level', 'ready')
        ->assertJsonPath('data.readiness.percent', 100)
        ->assertJsonPath('data.preparation.0.doneBy.name', $this->colleagueUser->name);

    // An agenda longer than the meeting is no longer ready.
    Passport::actingAs($this->user);
    saveAgenda($this->meetingId, [['title' => 'Demo', 'owner_id' => $this->employee->id, 'duration_minutes' => 90]])
        ->assertJsonPath('data.readiness.level', 'in_progress');
});

test('an owner may only tick their item; others cannot touch the checklist', function () {
    $itemId = $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Prepare figures', 'owner_id' => $this->colleague->id])->json('data.preparation.0.id');
    $otherId = $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Not theirs'])->json('data.preparation.1.id');

    Passport::actingAs($this->colleagueUser);
    $this->putJson(route('meeting.prep.update', [$this->meetingId, $itemId]), ['title' => 'Renamed'])->assertForbidden();
    $this->putJson(route('meeting.prep.update', [$this->meetingId, $otherId]), ['is_done' => true])->assertForbidden();
    $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Sneaky'])->assertForbidden();
    $this->putJson(route('meeting.prep.update', [$this->meetingId, $itemId]), ['is_done' => true])->assertOk();

    expect(Meeting::find($this->meetingId)->activities()->pluck('event')->all())->toContain('prep_item_added', 'prep_item_done');
});

test('the checklist can be reordered and items removed', function () {
    $first = $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'First'])->json('data.preparation.0.id');
    $second = $this->postJson(route('meeting.prep.store', $this->meetingId), ['title' => 'Second'])->json('data.preparation.1.id');

    $this->postJson(route('meeting.prep.reorder', $this->meetingId), ['item_ids' => [$second, $first]])
        ->assertOk()
        ->assertJsonPath('data.preparation.0.title', 'Second');
    $this->postJson(route('meeting.prep.reorder', $this->meetingId), ['item_ids' => [$second]])->assertUnprocessable();
    $this->deleteJson(route('meeting.prep.destroy', [$this->meetingId, $first]))->assertOk()->assertJsonCount(1, 'data.preparation');
});

/*
 * Agenda versions
 */

test('every agenda change is kept as a version with what changed', function () {
    saveAgenda($this->meetingId, [['title' => 'Intro', 'duration_minutes' => 5], ['title' => 'Demo', 'duration_minutes' => 30]])
        ->assertJsonPath('data.agenda_version', 1);
    $agenda = $this->getJson(route('meeting.show', $this->meetingId))->json('data.agenda');

    saveAgenda($this->meetingId, [
        ['id' => $agenda[1]['id'], 'title' => 'Live demo', 'duration_minutes' => 30],
        ['id' => $agenda[0]['id'], 'title' => 'Intro', 'duration_minutes' => 5],
        ['title' => 'Q&A', 'duration_minutes' => 10],
    ], ['base_version' => 1, 'note' => 'Demo first'])->assertJsonPath('data.agenda_version', 2);

    // Saving the same agenda again adds no version.
    $current = $this->getJson(route('meeting.show', $this->meetingId))->json('data.agenda');
    saveAgenda($this->meetingId, array_map(fn ($item) => array_intersect_key($item, array_flip(['id', 'title', 'duration_minutes'])), $current))
        ->assertJsonPath('data.agenda_version', 2);

    $this->getJson(route('meeting.agenda.versions', $this->meetingId))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.version', 2)
        ->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.0.summary', ['added' => 1, 'removed' => 0, 'changed' => 1, 'reordered' => true])
        ->assertJsonPath('data.0.note', 'Demo first')
        ->assertJsonPath('data.0.total_minutes', 45)
        ->assertJsonPath('data.1.items.1.title', 'Demo');
});

test('a save based on an older version is refused', function () {
    saveAgenda($this->meetingId, [['title' => 'Intro']]);
    saveAgenda($this->meetingId, [['title' => 'Intro'], ['title' => 'Demo']], ['base_version' => 1])->assertOk();

    saveAgenda($this->meetingId, [['title' => 'Mine']], ['base_version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Someone else changed the agenda. Reload it and try again.');
});

test('an older agenda can be restored as a new version', function () {
    saveAgenda($this->meetingId, [['title' => 'Intro', 'owner_id' => $this->colleague->id]]);
    saveAgenda($this->meetingId, [['title' => 'Something else']]);

    $this->postJson(route('meeting.agenda.restore', [$this->meetingId, 1]))
        ->assertOk()
        ->assertJsonPath('data.agenda_version', 3)
        ->assertJsonPath('data.agenda.0.title', 'Intro')
        ->assertJsonPath('data.agenda.0.owner_id', $this->colleague->id);

    expect(MeetingAgendaVersion::where('meeting_id', $this->meetingId)->where('version', 3)->value('note'))->toBe('Restored version 1');
    $this->postJson(route('meeting.agenda.restore', [$this->meetingId, 9]))->assertNotFound();

    Passport::actingAs($this->colleagueUser);
    $this->getJson(route('meeting.agenda.versions', $this->meetingId))->assertOk();
    $this->postJson(route('meeting.agenda.restore', [$this->meetingId, 1]))->assertForbidden();
});

test('an agenda from before version history is kept as version 1', function () {
    Meeting::find($this->meetingId)->agendaItems()->create(['position' => 0, 'title' => 'Old item']);

    saveAgenda($this->meetingId, [['title' => 'New item']])->assertJsonPath('data.agenda_version', 2);

    expect(MeetingAgendaVersion::where('meeting_id', $this->meetingId)->orderBy('version')->pluck('note')->all())
        ->toBe(['Agenda before version history', null]);
});

/*
 * Carry-forward
 */

function weeklySeries(): array
{
    $seriesId = test()->postJson(route('meeting.store'), [
        'title' => 'Weekly sync',
        'starts_at' => '2026-10-21 09:00',
        'ends_at' => '2026-10-21 09:30',
        'timezone' => 'UTC',
        'participants' => [['employee_id' => test()->colleague->id, 'is_required' => true]],
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ])->assertCreated()->json('data.series_id');

    return Meeting::where('series_id', $seriesId)->orderBy('starts_at')->pluck('id')->all();
}

test('unresolved items of the previous occurrence can be reviewed and carried once', function () {
    [$first, $second, $third] = weeklySeries();
    $open = MeetingActionItem::create(['meeting_id' => $first, 'title' => 'Fix the login bug', 'assignee_id' => $this->colleague->id, 'due_date' => '2026-10-25']);
    MeetingActionItem::create(['meeting_id' => $first, 'title' => 'Done already', 'task_id' => Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => TaskStatus::where('category', 'done')->value('id')])->id]);
    $stillOpenTask = Task::factory()->create(['company_id' => $this->company->id, 'title' => 'Write docs', 'assignee_id' => $this->employee->id]);
    MeetingActionItem::create(['meeting_id' => $first, 'title' => 'Write docs', 'task_id' => $stillOpenTask->id]);

    $this->getJson(route('meeting.show', $second))->assertJsonPath('data.carry_forward_count', 1);

    $candidates = $this->getJson(route('meeting.carry-forward.index', $second))->assertOk();
    expect($candidates->json('data.previous.id'))->toBe($first)
        ->and(collect($candidates->json('data.items'))->pluck('can_carry', 'title')->all())->toBe(['Fix the login bug' => true, 'Write docs' => false])
        ->and(collect($candidates->json('data.items'))->firstWhere('title', 'Write docs')['task']['title'])->toBe('Write docs');

    $this->postJson(route('meeting.carry-forward.store', $second), ['item_ids' => [$open->id]])
        ->assertOk()
        ->assertJsonPath('data.carried', 1)
        ->assertJsonPath('data.meeting.action_items.0.carried_from.meeting_id', $first)
        ->assertJsonPath('data.meeting.carry_forward_count', 0);

    // Repeating changes nothing.
    $this->postJson(route('meeting.carry-forward.store', $second), ['item_ids' => [$open->id]])
        ->assertOk()
        ->assertJsonPath('data.carried', 0)
        ->assertJsonPath('data.skipped.0.message', 'It was already carried to this meeting.');
    expect(MeetingActionItem::where('meeting_id', $second)->count())->toBe(1);

    $this->getJson(route('meeting.show', $first))->assertJsonPath('data.action_items.0.carried_to.0.meeting_id', $second);

    // Still open next week: it moves on again and counts how often it was deferred.
    $copy = MeetingActionItem::where('meeting_id', $second)->first();
    $next = $this->getJson(route('meeting.carry-forward.index', $third))->json('data.items');
    expect($next[0]['id'])->toBe($copy->id)->and($next[0]['times_carried'])->toBe(1);
});

test('items that are tasks, closed or from other meetings are skipped with a reason', function () {
    [$first, $second] = weeklySeries();
    $converted = MeetingActionItem::create(['meeting_id' => $first, 'title' => 'Tracked', 'task_id' => Task::factory()->create(['company_id' => $this->company->id])->id]);
    $elsewhere = MeetingActionItem::create(['meeting_id' => $this->meetingId, 'title' => 'Other meeting']);

    $this->postJson(route('meeting.carry-forward.store', $second), ['item_ids' => [$converted->id, $elsewhere->id]])
        ->assertOk()
        ->assertJsonPath('data.skipped.0.message', 'It is already a task; follow the task instead.')
        ->assertJsonPath('data.skipped.1.message', 'It is not an open item of the previous meeting.');

    $this->postJson(route('meeting.carry-forward.store', $first), ['item_ids' => [$converted->id]])
        ->assertUnprocessable();
    $this->postJson(route('meeting.carry-forward.store', $this->meetingId), ['item_ids' => [1]])->assertUnprocessable();
});

test('only people who run the meeting carry items forward', function () {
    [, $second] = weeklySeries();
    Passport::actingAs($this->colleagueUser);

    $this->getJson(route('meeting.carry-forward.index', $second))->assertForbidden();
    $this->getJson(route('meeting.show', $second))->assertJsonMissingPath('data.carry_forward_count');
});
