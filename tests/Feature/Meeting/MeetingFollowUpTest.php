<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionEscalation;
use App\Models\Meeting\MeetingMinutes;
use App\Models\Meeting\MeetingSeries;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\DepartmentSuperior;
use App\Models\Task\Task;
use App\Models\User;
use App\Notifications\Meeting\MeetingActionNotification;
use App\Services\Meeting\MeetingFollowUpService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-21 10:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);

    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    followUpPermissions($this->user, Permission::pluck('slug')->all());

    $this->owner = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);
    $this->ownerUser = createUser(['employee_id' => $this->owner->id]);
    followUpPermissions($this->ownerUser, ['meeting.access', 'task.access']);

    // One department head is in the meeting, the other is not and cannot open it.
    $this->head = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->headUser = createUser(['employee_id' => $this->head->id]);
    $this->outsideHead = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->outsideHeadUser = createUser(['employee_id' => $this->outsideHead->id]);
    foreach ([$this->headUser, $this->outsideHeadUser] as $user) {
        followUpPermissions($user, ['meeting.access']);
    }
    foreach ([$this->head, $this->outsideHead] as $head) {
        DepartmentSuperior::create(['department_id' => $this->department->id, 'employee_id' => $head->id, 'type' => 1, 'is_active' => true]);
    }

    Passport::actingAs($this->user);
    $this->meeting = Meeting::factory()->at('2026-10-14 09:00:00')
        ->withParticipants([$this->owner->id, $this->head->id])
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id, 'title' => 'Weekly sync']);
    $this->item = $this->meeting->actionItems()->create(['title' => 'Send the release notes', 'assignee_id' => $this->owner->id, 'due_date' => '2026-10-20']);
});

function followUpPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function deferItem(array $data)
{
    return test()->postJson(route('meeting.action-item.defer', [test()->meeting->id, test()->item->id]), $data);
}

/*
 * Deferral
 */

test('the owner defers an action item with a reason, even after the minutes are approved', function () {
    MeetingMinutes::create(['meeting_id' => $this->meeting->id, 'status' => MeetingMinutes::STATUS_APPROVED, 'current_version' => 1, 'approved_version' => 1]);
    Passport::actingAs($this->ownerUser);

    deferItem(['due_date' => '2026-10-28'])->assertJsonValidationErrors('reason');
    deferItem(['due_date' => '2026-10-19', 'reason' => 'x'])->assertJsonValidationErrors('due_date');

    deferItem(['due_date' => '2026-10-28', 'reason' => 'Waiting for legal review'])
        ->assertOk()
        ->assertJsonPath('data.action_items.0.due_date', '2026-10-28')
        ->assertJsonPath('data.action_items.0.deferral_count', 1)
        ->assertJsonPath('data.action_items.0.deferrals.0.from_date', '2026-10-20')
        ->assertJsonPath('data.action_items.0.deferrals.0.reason', 'Waiting for legal review');

    deferItem(['due_date' => '2026-10-27', 'reason' => 'Earlier'])->assertJsonValidationErrors('due_date');
    expect($this->meeting->activities()->where('event', 'action_deferred')->count())->toBe(1);
});

test('people who neither own nor run the meeting cannot defer', function () {
    Passport::actingAs($this->headUser);

    deferItem(['due_date' => '2026-10-28', 'reason' => 'Busy'])->assertForbidden();
});

test('deferring a converted item moves its task and keeps the agreed date', function () {
    $task = Task::factory()->createdBy($this->user)->create(['company_id' => $this->company->id, 'due_date' => '2026-10-20', 'assignee_id' => $this->owner->id]);
    $this->item->update(['task_id' => $task->id, 'converted_at' => now()]);

    deferItem(['due_date' => '2026-10-30', 'reason' => 'Supplier delay'])
        ->assertOk()
        ->assertJsonPath('data.action_items.0.due_date', '2026-10-20')
        ->assertJsonPath('data.action_items.0.effective_due_date', '2026-10-30');

    expect($task->refresh()->due_date->toDateString())->toBe('2026-10-30');
});

/*
 * Escalation
 */

test('overdue items go to the owner first, then to managers who can open the meeting, once each', function () {
    $service = app(MeetingFollowUpService::class);

    expect($service->escalateOverdue(CarbonImmutable::parse('2026-10-21')))->toBe(1)
        ->and($service->escalateOverdue(CarbonImmutable::parse('2026-10-22')))->toBe(0)
        ->and($this->ownerUser->notifications()->first()->data['kind'])->toBe(MeetingActionNotification::OVERDUE);

    // Three days late: the organizer and the head in the meeting; the other head cannot open it.
    expect($service->escalateOverdue(CarbonImmutable::parse('2026-10-23')))->toBe(3)
        ->and($this->user->notifications()->first()->data['kind'])->toBe(MeetingActionNotification::ESCALATED)
        ->and($this->headUser->notifications()->count())->toBe(1)
        ->and($this->outsideHeadUser->notifications()->count())->toBe(0)
        ->and($service->escalateOverdue(CarbonImmutable::parse('2026-10-24')))->toBe(0);
});

test('a missed run sends only the highest level, and a deferral starts the levels over', function () {
    $service = app(MeetingFollowUpService::class);
    $service->escalateOverdue(CarbonImmutable::parse('2026-10-25'));

    expect(MeetingActionEscalation::whereDate('due_date', '2026-10-20')->pluck('level')->sort()->values()->all())->toBe([1, 2])
        ->and($this->ownerUser->notifications()->count())->toBe(1);

    deferItem(['due_date' => '2026-10-22', 'reason' => 'Client asked for changes'])->assertOk();
    expect($service->escalateOverdue(CarbonImmutable::parse('2026-10-23')))->toBe(1);
});

test('owners can switch overdue notices off', function () {
    $this->ownerUser->forceFill(['notification_preferences' => ['off' => [MeetingActionNotification::OVERDUE]]])->save();

    app(MeetingFollowUpService::class)->escalateOverdue(CarbonImmutable::parse('2026-10-21'));

    expect($this->ownerUser->notifications()->count())->toBe(0);
});

test('the bell shows meeting notices and hides them once the meeting is out of reach', function () {
    app(MeetingFollowUpService::class)->escalateOverdue(CarbonImmutable::parse('2026-10-21'));
    Passport::actingAs($this->ownerUser);

    $this->getJson(route('notification.index'))->assertOk()
        ->assertJsonPath('data.0.kind', 'action_overdue')
        ->assertJsonPath('data.0.meeting.title', 'Weekly sync')
        ->assertJsonPath('data.0.action_item.title', 'Send the release notes')
        ->assertJsonPath('data.0.details.days_overdue', 1);

    $this->meeting->participants()->where('employee_id', $this->owner->id)->delete();
    $this->getJson(route('notification.index'))
        ->assertJsonPath('data.0.is_accessible', false)
        ->assertJsonPath('data.0.meeting.title', null);
});

/*
 * Feedback
 */

test('participants give feedback after the meeting; others see totals, organizers see unsigned comments', function () {
    Passport::actingAs($this->ownerUser);
    $this->putJson(route('meeting.feedback.save', $this->meeting->id), ['rating' => 6])->assertJsonValidationErrors('rating');
    $this->putJson(route('meeting.feedback.save', $this->meeting->id), ['rating' => 4, 'clear_outcomes' => true, 'comment' => 'Too long'])
        ->assertOk()
        ->assertJsonPath('data.mine.rating', 4)
        ->assertJsonPath('data.comments', null);
    $this->putJson(route('meeting.feedback.save', $this->meeting->id), ['rating' => 3, 'clear_outcomes' => false])->assertOk();

    Passport::actingAs($this->headUser);
    $this->putJson(route('meeting.feedback.save', $this->meeting->id), ['rating' => 5, 'clear_outcomes' => true])->assertOk();

    Passport::actingAs($this->user);
    $this->getJson(route('meeting.feedback.show', $this->meeting->id))
        ->assertOk()
        ->assertJsonPath('data.summary.responses', 2)
        ->assertJsonPath('data.summary.participants', 3)
        ->assertJsonPath('data.summary.average', 4)
        ->assertJsonPath('data.summary.clear_outcomes_percent', 50)
        ->assertJsonCount(0, 'data.comments');
});

test('feedback opens when the meeting ends and closes after the window', function () {
    $upcoming = Meeting::factory()->at('2026-10-25 09:00:00')->withParticipants([$this->owner->id])->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);
    Passport::actingAs($this->ownerUser);
    $this->putJson(route('meeting.feedback.save', $upcoming->id), ['rating' => 4])->assertUnprocessable();

    $this->travelTo('2026-10-29 10:00:00');
    $this->putJson(route('meeting.feedback.save', $this->meeting->id), ['rating' => 4])->assertUnprocessable();
    $this->getJson(route('meeting.feedback.show', $this->meeting->id))->assertJsonPath('data.can_answer', false);
});

/*
 * Report
 */

test('the meeting report adds feedback, deferrals, escalations, a trend and a follow-up list', function () {
    $this->meeting->feedback()->create(['employee_id' => $this->owner->id, 'rating' => 4]);
    $this->meeting->feedback()->create(['employee_id' => $this->head->id, 'rating' => 2]);
    deferItem(['due_date' => '2026-10-22', 'reason' => 'Waiting for numbers'])->assertOk();
    $this->travelTo('2026-10-26 10:00:00');
    app(MeetingFollowUpService::class)->escalateOverdue(CarbonImmutable::parse('2026-10-26'));

    $report = $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();

    $report->assertJsonPath('data.totals.feedback_average', 3)
        ->assertJsonPath('data.totals.feedback_response_percent', 67)
        ->assertJsonPath('data.totals.actions_overdue', 1)
        ->assertJsonPath('data.totals.actions_deferred', 1)
        ->assertJsonPath('data.totals.actions_escalated', 1)
        ->assertJsonPath('data.trend.unit', 'week')
        ->assertJsonPath('data.follow_up.0.title', 'Send the release notes')
        ->assertJsonPath('data.follow_up.0.days_overdue', 4)
        ->assertJsonPath('data.follow_up.0.last_reason', 'Waiting for numbers')
        ->assertJsonPath('data.follow_up.0.escalation_level', 2);
    expect(collect($report->json('data.trend.buckets'))->firstWhere('from', '2026-10-10')['held'])->toBe(1);

    $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01', 'to' => '2026-10-31', 'department_id' => Department::factory()->create()->id]))
        ->assertJsonPath('data.totals.actions', 0);
});

test('choosing a series lists each of its meetings in date order', function () {
    $series = MeetingSeries::create([
        'company_id' => $this->company->id, 'frequency' => 'weekly', 'start_date' => '2026-10-07', 'start_time' => '09:00',
        'duration_minutes' => 30, 'timezone' => 'UTC', 'template' => ['title' => 'Standup'],
    ]);
    foreach (['2026-10-07', '2026-10-14'] as $date) {
        Meeting::factory()->at("{$date} 09:00:00", 30)->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id, 'title' => 'Standup', 'series_id' => $series->id, 'occurrence_date' => $date]);
    }

    $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01', 'to' => '2026-10-31']))
        ->assertJsonPath('data.rows.0.key', "series-{$series->id}");

    $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01', 'to' => '2026-10-31', 'series_id' => $series->id]))
        ->assertOk()
        ->assertJsonPath('data.series_title', 'Standup')
        ->assertJsonCount(2, 'data.rows')
        ->assertJsonPath('data.rows.0.starts_at', '2026-10-07T09:00:00+00:00');
});
