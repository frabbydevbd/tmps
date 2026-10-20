<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-19 08:00:00');

    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->other = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->statuses = TaskStatus::pluck('id', 'category');
});

/**
 * A meeting the acting user is invited to, organized by someone else.
 */
function myMeeting(string $startsAt, int $minutes = 60, array $attributes = []): Meeting
{
    return Meeting::factory()
        ->at($startsAt, $minutes)
        ->withParticipants([test()->employee->id])
        ->create(['company_id' => test()->company->id, 'organizer_id' => test()->other->id, ...$attributes]);
}

function setMyAttendance(Meeting $meeting, ?string $attendance, string $rsvp = 'accepted'): void
{
    $meeting->participants()->where('employee_id', test()->employee->id)->update(['attendance' => $attendance, 'rsvp' => $rsvp]);
}

function onlyMyWorkPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

test('the meeting record lists upcoming meetings, recent ones with attendance and open action items', function () {
    $today = myMeeting('2026-10-19 10:00:00', 30);
    $nextWeek = myMeeting('2026-10-26 09:00:00', 90);
    myMeeting('2026-11-20 09:00:00');
    $attended = myMeeting('2026-10-15 09:00:00', 45);
    $missed = myMeeting('2026-10-12 09:00:00');
    myMeeting('2026-08-01 09:00:00');
    setMyAttendance($attended, 'attended');
    setMyAttendance($missed, 'apologies');
    Meeting::factory()->at('2026-10-20 09:00:00')->create(['company_id' => $this->company->id]);

    $open = MeetingActionItem::create(['meeting_id' => $attended->id, 'title' => 'Send the revised budget', 'assignee_id' => $this->employee->id, 'due_date' => '2026-10-21']);
    $doneTask = Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => $this->statuses['done']]);
    MeetingActionItem::create(['meeting_id' => $attended->id, 'title' => 'Already done', 'assignee_id' => $this->employee->id, 'task_id' => $doneTask->id]);
    MeetingActionItem::create(['meeting_id' => $attended->id, 'title' => 'Someone else', 'assignee_id' => $this->other->id]);

    $response = $this->getJson(route('my-work.meetings'))->assertOk();

    expect(collect($response->json('data.upcoming'))->pluck('id')->all())->toBe([$today->id, $nextWeek->id])
        ->and(collect($response->json('data.past'))->pluck('id')->all())->toBe([$attended->id, $missed->id])
        ->and($response->json('data.past.0.my_attendance'))->toBe('attended')
        ->and($response->json('data.upcoming.0.abilities.respond'))->toBeTrue()
        ->and(collect($response->json('data.action_items'))->pluck('id')->all())->toBe([$open->id])
        ->and($response->json('data.action_items.0.meeting.code'))->toBe($attended->code)
        ->and($response->json('data.totals'))->toMatchArray([
            'upcoming' => 2,
            'today' => 1,
            'upcoming_minutes' => 120,
            // Both invitations are still unanswered.
            'pending_rsvp' => 2,
            'past' => 2,
            'past_minutes' => 105,
            'attended' => 1,
            'apologies' => 1,
            'no_show' => 0,
            'open_action_items' => 1,
        ]);
});

test('cancelled meetings stay in upcoming so the person notices, but not in the past record', function () {
    $cancelled = myMeeting('2026-10-21 09:00:00', 60, ['status' => Meeting::STATUS_CANCELLED, 'cancelled_at' => now()]);
    myMeeting('2026-10-14 09:00:00', 60, ['status' => Meeting::STATUS_CANCELLED, 'cancelled_at' => now()]);
    myMeeting('2026-10-22 09:00:00')->participants()->where('employee_id', $this->employee->id)->update(['rsvp' => 'invited']);

    $response = $this->getJson(route('my-work.meetings'))->assertOk();

    expect(collect($response->json('data.upcoming'))->firstWhere('id', $cancelled->id)['status'])->toBe('cancelled')
        ->and($response->json('data.past'))->toBe([])
        ->and($response->json('data.totals.upcoming'))->toBe(1)
        ->and($response->json('data.totals.pending_rsvp'))->toBe(1);
});

test('confidential meetings of others never show up', function () {
    Meeting::factory()->at('2026-10-20 09:00:00')->visibility(Meeting::VISIBILITY_CONFIDENTIAL)->create(['company_id' => $this->company->id]);

    $this->getJson(route('my-work.meetings'))->assertOk()->assertJsonPath('data.upcoming', []);
});

test('the converted task shows its details only when the person may open it', function () {
    $meeting = myMeeting('2026-10-15 09:00:00');
    $hidden = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    MeetingActionItem::create(['meeting_id' => $meeting->id, 'title' => 'Hidden follow-up', 'assignee_id' => $this->employee->id, 'task_id' => $hidden->id]);
    onlyMyWorkPermissions($this->user, ['task.access', 'meeting.access']);

    $this->getJson(route('my-work.meetings'))
        ->assertOk()
        ->assertJsonPath('data.action_items.0.task', ['id' => $hidden->id, 'code' => $hidden->code, 'can_view' => false]);
});

test('the meeting record needs meeting access', function () {
    onlyMyWorkPermissions($this->user, ['task.access']);

    $this->getJson(route('my-work.meetings'))->assertForbidden();
    $this->getJson(route('my-work.overview'))->assertOk()->assertJsonPath('data.meetings_today', null);
});

test('the overview counts today\'s meetings in the person\'s timezone and names the next one', function () {
    myMeeting('2026-10-19 03:00:00', 30);
    $next = myMeeting('2026-10-19 09:00:00', 60);
    // 19:30 UTC on the 19th is already the 20th in Dhaka.
    myMeeting('2026-10-19 19:30:00', 30);

    $this->getJson(route('my-work.overview', ['timezone' => 'Asia/Dhaka']))
        ->assertOk()
        ->assertJsonPath('data.meetings_today.count', 2)
        ->assertJsonPath('data.meetings_today.minutes', 90)
        ->assertJsonPath('data.meetings_today.next.id', $next->id);
});

test('history shows the meetings the person took part in, day by day', function () {
    $standup = myMeeting('2026-10-15 09:00:00', 15);
    setMyAttendance($standup, 'attended');
    $organized = Meeting::factory()->at('2026-10-16 11:00:00', 45)->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);

    $response = $this->getJson(route('my-work.history'))->assertOk();
    $days = collect($response->json('data.days'))->keyBy('date');

    expect($days['2026-10-15']['meetings'][0])->toMatchArray(['id' => $standup->id, 'role' => 'participant', 'attendance' => 'attended', 'duration_minutes' => 15])
        ->and($days['2026-10-16']['meetings'][0])->toMatchArray(['id' => $organized->id, 'role' => 'organizer'])
        ->and($response->json('data.totals.meetings'))->toBe(2)
        ->and($response->json('data.totals.meeting_minutes'))->toBe(60);
});
