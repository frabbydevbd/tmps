<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActivity;
use App\Models\Meeting\MeetingSeries;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\User;
use App\Notifications\Meeting\MeetingNotification;
use App\Services\Meeting\MeetingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
    $this->guest = Employee::factory()->create(['company_id' => $this->company->id]);
});

/**
 * Restrict a user to the given permissions (no all.meeting.access).
 *
 * @param  array<int, string>  $slugs
 */
function restrictMeetingUser(User $user, array $slugs = ['meeting.access', 'meeting.create', 'meeting.edit', 'meeting.destroy', 'task.access']): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
    // Scoped users see their own company only.
    DB::table('user_company_scopes')->insertOrIgnore(['user_id' => $user->id, 'company_id' => test()->company->id]);
    getMyCompanyIds($user->id, true);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function meetingPayload(array $overrides = []): array
{
    return [
        'title' => 'Sprint review',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'UTC',
        'participants' => [['employee_id' => test()->colleague->id, 'is_required' => true], ['employee_id' => test()->guest->id, 'is_required' => false]],
        ...$overrides,
    ];
}

function scheduleMeeting(array $overrides = [])
{
    return test()->postJson(route('meeting.store'), meetingPayload($overrides));
}

/*
 * Scheduling
 */

test('a meeting is organized by its creator, who has accepted, and everyone else is invited', function () {
    $response = scheduleMeeting()->assertCreated()
        ->assertJsonPath('data.title', 'Sprint review')
        ->assertJsonPath('data.organizer.id', $this->employee->id)
        ->assertJsonPath('data.my_rsvp', 'accepted')
        ->assertJsonPath('data.rsvp_counts.invited', 2)
        ->assertJsonPath('data.conflicts', []);

    $meeting = Meeting::findOrFail($response->json('data.id'));
    expect($meeting->code)->toBe(Meeting::codeFor($meeting->id))
        ->and($meeting->company_id)->toBe($this->company->id)
        ->and($meeting->participants()->where('employee_id', $this->guest->id)->value('is_required'))->toBeFalse()
        ->and(MeetingActivity::where('meeting_id', $meeting->id)->where('event', 'created')->exists())->toBeTrue();

    Notification::assertSentTo($this->colleagueUser, MeetingNotification::class, fn ($notification) => $notification->kind === MeetingNotification::INVITED);
    Notification::assertNotSentTo($this->user, MeetingNotification::class);
});

test('times are entered in the meeting timezone and stored in UTC', function () {
    scheduleMeeting(['starts_at' => '2026-11-02 09:00', 'ends_at' => '2026-11-02 09:30', 'timezone' => 'Asia/Dhaka'])
        ->assertCreated()
        ->assertJsonPath('data.starts_at', '2026-11-02T03:00:00+00:00')
        ->assertJsonPath('data.duration_minutes', 30)
        ->assertJsonPath('data.timezone', 'Asia/Dhaka');
});

test('a meeting must end after it starts', function () {
    scheduleMeeting(['ends_at' => '2026-10-22 10:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
});

test('people outside the user scope cannot be invited', function () {
    restrictMeetingUser($this->user);
    $outsider = Employee::factory()->create(['company_id' => Company::factory()->create()->id]);

    scheduleMeeting(['participants' => [['employee_id' => $outsider->id]]])->assertUnprocessable();
});

test('a project meeting needs a project the user can see', function () {
    $project = Project::factory()->createdBy($this->colleagueUser)->create(['company_id' => $this->company->id, 'manager_id' => $this->colleague->id]);
    restrictMeetingUser($this->user);

    scheduleMeeting(['project_id' => $project->id])->assertUnprocessable()->assertJsonValidationErrors('project_id');

    $project->members()->attach($this->employee->id);
    scheduleMeeting(['project_id' => $project->id])->assertCreated()->assertJsonPath('data.project.id', $project->id);
});

/*
 * Recurrence
 */

test('a weekly series creates one meeting per matching weekday', function () {
    $response = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 09:15',
        'recurrence' => ['frequency' => 'weekly', 'weekdays' => [1, 3], 'end_type' => 'count', 'max_occurrences' => 4],
    ])->assertCreated();

    $series = MeetingSeries::findOrFail($response->json('data.series_id'));
    expect($series->meetings()->orderBy('starts_at')->pluck('occurrence_date')->map->toDateString()->all())
        ->toBe(['2026-10-26', '2026-10-28', '2026-11-02', '2026-11-04']);
});

test('a series keeps its local start time across a daylight saving change', function () {
    $response = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 10:00',
        'timezone' => 'America/New_York',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 2],
    ])->assertCreated();

    $starts = Meeting::where('series_id', $response->json('data.series_id'))->orderBy('starts_at')->pluck('starts_at')
        ->map(fn ($time) => $time->utc()->format('Y-m-d H:i'))->all();
    expect($starts)->toBe(['2026-10-26 13:00', '2026-11-02 14:00']);
});

test('monthly series on the 31st fall back to the last day of short months', function () {
    $response = scheduleMeeting([
        'starts_at' => '2027-01-31 10:00',
        'ends_at' => '2027-01-31 11:00',
        'recurrence' => ['frequency' => 'monthly', 'end_type' => 'count', 'max_occurrences' => 3],
    ])->assertCreated();

    expect(Meeting::where('series_id', $response->json('data.series_id'))->orderBy('starts_at')->pluck('occurrence_date')->map->toDateString()->all())
        ->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

test('extending open-ended series never duplicates occurrences', function () {
    $response = scheduleMeeting([
        'starts_at' => '2026-10-21 09:00',
        'ends_at' => '2026-10-21 09:15',
        'recurrence' => ['frequency' => 'daily', 'end_type' => 'never'],
    ])->assertCreated();
    $series = MeetingSeries::findOrFail($response->json('data.series_id'));
    $initial = $series->meetings()->count();

    $this->travel(10)->days();
    app(MeetingService::class)->extendOpenSeries();
    app(MeetingService::class)->extendOpenSeries();

    // Generated through 90 days after the new today, with no date twice.
    expect($series->meetings()->max('occurrence_date'))->toStartWith('2027-01-28')
        ->and($series->meetings()->count())->toBe($initial + 9)
        ->and($series->meetings()->count())->toBe($series->meetings()->distinct()->count('occurrence_date'));
});

test('editing one occurrence makes it an exception that series edits leave alone', function () {
    $seriesId = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 09:30',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ])->json('data.series_id');
    [$first, $second, $third] = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->get()->all();

    $this->patchJson(route('meeting.update', $second->id), ['title' => 'Special edition', 'lock_version' => $second->lock_version])
        ->assertOk()
        ->assertJsonPath('data.is_exception', true);

    $this->patchJson(route('meeting.update', $first->id), ['title' => 'Weekly sync', 'scope' => 'all', 'lock_version' => $first->lock_version])->assertOk();

    expect($second->refresh()->title)->toBe('Special edition')
        ->and($third->refresh()->title)->toBe('Weekly sync');
});

test('changing this and following occurrences splits the series and keeps earlier ones', function () {
    $seriesId = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 09:30',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ])->json('data.series_id');
    [$first, $second, $third] = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->get()->all();
    $third->participants()->where('employee_id', $this->colleague->id)->update(['rsvp' => 'accepted']);

    $this->patchJson(route('meeting.update', $second->id), [
        'title' => 'Moved sync',
        'starts_at' => '2026-11-02 14:00',
        'ends_at' => '2026-11-02 14:30',
        'scope' => 'following',
        'lock_version' => $second->lock_version,
    ])->assertOk();

    expect($first->refresh()->title)->toBe('Sprint review')
        ->and($first->series_id)->toBe($seriesId)
        ->and($second->refresh()->series_id)->not->toBe($seriesId)
        ->and($second->starts_at->format('H:i'))->toBe('14:00')
        ->and($third->refresh()->title)->toBe('Moved sync')
        ->and($third->participants()->where('employee_id', $this->colleague->id)->value('rsvp'))->toBe('accepted')
        ->and(MeetingSeries::find($seriesId)->end_date->toDateString())->toBe('2026-11-01');
});

test('edits are guarded by lock_version', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), ['title' => 'Stale', 'lock_version' => $meeting->lock_version + 5])
        ->assertStatus(409);
});

test('rescheduling is recorded and participants are told', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), [
        'starts_at' => '2026-10-23 10:00',
        'ends_at' => '2026-10-23 11:00',
        'reason' => 'Room clash',
        'lock_version' => $meeting->lock_version,
    ])->assertOk();

    $activity = MeetingActivity::where('meeting_id', $meeting->id)->where('event', 'rescheduled')->firstOrFail();
    expect($activity->reason)->toBe('Room clash')
        ->and($activity->changes['starts_at']['to'])->toBe('2026-10-23T10:00:00+00:00');
    Notification::assertSentTo($this->colleagueUser, MeetingNotification::class, fn ($notification) => $notification->kind === MeetingNotification::UPDATED);
});

/*
 * Cancelling
 */

test('cancelling keeps the meeting with its reason and notifies participants', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));

    $this->postJson(route('meeting.cancel', $meeting->id), ['reason' => 'Release slipped'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'Release slipped');

    $this->patchJson(route('meeting.update', $meeting->id), ['title' => 'Again', 'lock_version' => $meeting->refresh()->lock_version])->assertUnprocessable();
    $this->getJson(route('meeting.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('meeting.index', ['with_cancelled' => 1]))->assertJsonCount(1, 'data');
    Notification::assertSentTo($this->colleagueUser, MeetingNotification::class, fn ($notification) => $notification->kind === MeetingNotification::CANCELLED);
});

test('cancelling this and following ends the series but keeps earlier meetings', function () {
    $seriesId = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 09:30',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'never'],
    ])->json('data.series_id');
    [$first, $second] = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->take(2)->get()->all();

    $this->postJson(route('meeting.cancel', $second->id), ['scope' => 'following'])->assertOk();

    expect($first->refresh()->status)->toBe('scheduled')
        ->and(Meeting::where('series_id', $seriesId)->where('starts_at', '>=', $second->starts_at)->where('status', 'scheduled')->count())->toBe(0);

    app(MeetingService::class)->extendOpenSeries();
    expect(Meeting::where('series_id', $seriesId)->where('status', 'scheduled')->count())->toBe(1);
});

/*
 * Conflicts
 */

test('overlapping meetings of participants are reported, and private ones show as busy', function () {
    $other = Employee::factory()->create(['company_id' => $this->company->id]);
    Meeting::factory()->createdBy($this->colleagueUser)
        ->at('2026-10-22 10:30:00')
        ->visibility(Meeting::VISIBILITY_CONFIDENTIAL)
        ->create(['company_id' => $this->company->id, 'organizer_id' => $other->id, 'title' => 'Salary review'])
        ->participants()->create(['employee_id' => $this->colleague->id, 'is_required' => true]);

    $this->postJson(route('meeting.conflicts'), meetingPayload())
        ->assertOk()
        ->assertJsonPath('data.0.employee.id', $this->colleague->id)
        ->assertJsonPath('data.0.meeting.title', 'Busy')
        ->assertJsonPath('data.0.meeting.id', null);

    scheduleMeeting()->assertCreated()->assertJsonCount(1, 'data.conflicts');

    config(['meetings.conflict_policy' => 'block']);
    scheduleMeeting()->assertUnprocessable()->assertJsonValidationErrors('starts_at');
});

test('declined and cancelled meetings are not conflicts', function () {
    $busy = Meeting::factory()->at('2026-10-22 10:00:00')->create(['company_id' => $this->company->id]);
    $busy->participants()->create(['employee_id' => $this->colleague->id, 'rsvp' => 'declined']);
    Meeting::factory()->at('2026-10-22 10:00:00')->withParticipants([$this->guest->id])
        ->create(['company_id' => $this->company->id, 'status' => 'cancelled']);

    $this->postJson(route('meeting.conflicts'), meetingPayload())->assertOk()->assertJsonCount(0, 'data');
});

/*
 * Visibility and access
 */

test('confidential meetings are hidden from meeting admins but open to participants', function () {
    $meeting = Meeting::factory()->createdBy($this->colleagueUser)
        ->visibility(Meeting::VISIBILITY_CONFIDENTIAL)
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);

    $this->getJson(route('meeting.show', $meeting->id))->assertNotFound();

    $meeting->participants()->create(['employee_id' => $this->employee->id]);
    $this->getJson(route('meeting.show', $meeting->id))->assertOk()->assertJsonPath('data.abilities.manage', false);
});

test('participant meetings are visible to admins, public ones to the company', function () {
    $private = Meeting::factory()->createdBy($this->colleagueUser)->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);
    $public = Meeting::factory()->createdBy($this->colleagueUser)->visibility(Meeting::VISIBILITY_PUBLIC)
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);

    $this->getJson(route('meeting.show', $private->id))->assertOk()->assertJsonPath('data.abilities.manage', true);

    restrictMeetingUser($this->user);
    $this->getJson(route('meeting.show', $private->id))->assertNotFound();
    $this->getJson(route('meeting.show', $public->id))->assertOk()->assertJsonPath('data.abilities.manage', false);
});

test('participants can view a meeting but not change it', function () {
    restrictMeetingUser($this->user);
    $meeting = Meeting::factory()->createdBy($this->colleagueUser)->withParticipants([$this->employee->id])
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);

    $this->patchJson(route('meeting.update', $meeting->id), ['title' => 'Mine now', 'lock_version' => 0])->assertForbidden();
    $this->postJson(route('meeting.cancel', $meeting->id))->assertForbidden();
});

test('meetings need the meeting permission', function () {
    restrictMeetingUser($this->user, ['task.access']);

    $this->getJson(route('meeting.index'))->assertForbidden();
});

/*
 * Responses and attendance
 */

test('invited people respond, for one meeting or the rest of a series', function () {
    $seriesId = scheduleMeeting([
        'starts_at' => '2026-10-26 09:00',
        'ends_at' => '2026-10-26 09:30',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ])->json('data.series_id');
    [$first, $second, $third] = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->get()->all();

    Passport::actingAs($this->colleagueUser);
    $this->colleagueUser->role->permissions()->sync(Permission::where('slug', 'meeting.access')->pluck('id'));
    cache()->forget("role:{$this->colleagueUser->role_id}:permissions");

    $this->postJson(route('meeting.rsvp', $second->id), ['response' => 'declined', 'note' => 'On leave', 'scope' => 'following'])
        ->assertOk()
        ->assertJsonPath('data.my_rsvp', 'declined');

    $rsvp = fn (Meeting $meeting) => $meeting->participants()->where('employee_id', $this->colleague->id)->value('rsvp');
    expect($rsvp($first))->toBe('invited')->and($rsvp($third))->toBe('declined')
        ->and(MeetingActivity::where('event', 'responded')->count())->toBe(2);
});

test('only invited people can respond', function () {
    $meeting = Meeting::factory()->createdBy($this->colleagueUser)->visibility(Meeting::VISIBILITY_PUBLIC)
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);

    $this->postJson(route('meeting.rsvp', $meeting->id), ['response' => 'accepted'])->assertForbidden();
});

test('attendance is recorded by the organizer once the meeting has started', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));
    $entries = ['entries' => [['employee_id' => $this->colleague->id, 'attendance' => 'attended'], ['employee_id' => $this->guest->id, 'attendance' => 'apologies']]];

    $this->postJson(route('meeting.attendance', $meeting->id), $entries)->assertUnprocessable();

    $this->travelTo(now()->parse('2026-10-22 10:05:00'));
    $this->postJson(route('meeting.attendance', $meeting->id), $entries)->assertOk()
        ->assertJsonPath('data.participants.1.attendance', 'attended');

    $outsider = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->postJson(route('meeting.attendance', $meeting->id), ['entries' => [['employee_id' => $outsider->id, 'attendance' => 'attended']]])
        ->assertUnprocessable();
});

/*
 * Agenda
 */

test('the agenda is saved in order and warns when it runs over the meeting', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));

    $response = $this->putJson(route('meeting.agenda', $meeting->id), ['items' => [
        ['title' => 'Demo', 'owner_id' => $this->colleague->id, 'duration_minutes' => 40],
        ['title' => 'Retro', 'duration_minutes' => 30],
    ]])->assertOk()
        ->assertJsonPath('data.agenda.0.title', 'Demo')
        ->assertJsonPath('data.agenda_minutes', 70)
        ->assertJsonPath('data.agenda_overrun_minutes', 10);

    $demoId = $response->json('data.agenda.0.id');
    $this->putJson(route('meeting.agenda', $meeting->id), ['items' => [
        ['title' => 'Retro', 'duration_minutes' => 30],
        ['id' => $demoId, 'title' => 'Demo', 'duration_minutes' => 20],
    ]])->assertOk()
        ->assertJsonPath('data.agenda.1.id', $demoId)
        ->assertJsonCount(2, 'data.agenda')
        ->assertJsonPath('data.agenda_overrun_minutes', 0);
});

/*
 * Action items
 */

test('an action item becomes a task in the meeting project, once', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $meeting = Meeting::findOrFail(scheduleMeeting(['project_id' => $project->id])->json('data.id'));

    $itemId = $this->postJson(route('meeting.action-item.store', $meeting->id), [
        'title' => 'Send the demo recording', 'assignee_id' => $this->colleague->id, 'due_date' => '2026-10-30',
    ])->assertCreated()->json('data.action_items.0.id');

    $this->postJson(route('meeting.action-item.convert', [$meeting->id, $itemId]))
        ->assertOk()
        ->assertJsonPath('data.action_items.0.task.can_view', true)
        ->assertJsonPath('data.action_items.0.task.status.category', 'todo');

    $task = Task::withoutGlobalScopes()->where('title', 'Send the demo recording')->firstOrFail();
    expect($task->project_id)->toBe($project->id)
        ->and($task->assignee_id)->toBe($this->colleague->id)
        ->and($task->due_date->toDateString())->toBe('2026-10-30')
        ->and($task->origin_type)->toBe('meeting')
        ->and($task->origin_id)->toBe($meeting->id);

    $this->postJson(route('meeting.action-item.convert', [$meeting->id, $itemId]))->assertUnprocessable();
    $this->putJson(route('meeting.action-item.update', [$meeting->id, $itemId]), ['title' => 'Changed'])->assertUnprocessable();
});

test('converting needs permission to create tasks', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));
    $itemId = $this->postJson(route('meeting.action-item.store', $meeting->id), ['title' => 'Book a room'])->json('data.action_items.0.id');

    restrictMeetingUser($this->user);
    $this->postJson(route('meeting.action-item.convert', [$meeting->id, $itemId]))->assertForbidden();
});

test('action items belong to their meeting', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));
    $other = Meeting::findOrFail(scheduleMeeting(['title' => 'Other'])->json('data.id'));
    $itemId = $this->postJson(route('meeting.action-item.store', $meeting->id), ['title' => 'Book a room'])->json('data.action_items.0.id');

    $this->deleteJson(route('meeting.action-item.destroy', [$other->id, $itemId]))->assertNotFound();
    $this->deleteJson(route('meeting.action-item.destroy', [$meeting->id, $itemId]))->assertOk()->assertJsonCount(0, 'data.action_items');
});

/*
 * Lists, summary and reminders
 */

test('the list filters by date range and involvement', function () {
    scheduleMeeting();
    scheduleMeeting(['title' => 'Next week', 'starts_at' => '2026-10-29 10:00', 'ends_at' => '2026-10-29 11:00']);
    Meeting::factory()->createdBy($this->colleagueUser)->create(['company_id' => $this->company->id, 'organizer_id' => $this->colleague->id]);

    $this->getJson(route('meeting.index', ['from' => '2026-10-22 00:00:00', 'to' => '2026-10-23 00:00:00', 'involvement' => 'mine']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Sprint review');

    $this->getJson(route('meeting.summary'))->assertOk()
        ->assertJsonPath('data.this_week', 1)
        ->assertJsonPath('data.today', 0);
});

test('reminders go out once, shortly before the start, to people who have not declined', function () {
    $meeting = Meeting::findOrFail(scheduleMeeting()->json('data.id'));
    $meeting->participants()->where('employee_id', $this->guest->id)->update(['rsvp' => 'declined']);
    $guestUser = createUser(['employee_id' => $this->guest->id]);

    $this->travelTo(now()->parse('2026-10-22 09:50:00'));
    expect(app(MeetingService::class)->sendReminders())->toBe(1)
        ->and(app(MeetingService::class)->sendReminders())->toBe(0);

    Notification::assertSentTo($this->colleagueUser, MeetingNotification::class, fn ($notification) => $notification->kind === MeetingNotification::REMINDER);
    Notification::assertNotSentTo($guestUser, MeetingNotification::class);
});
