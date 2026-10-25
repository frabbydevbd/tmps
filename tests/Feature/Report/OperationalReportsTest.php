<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingMinutes;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskRecurrence;
use App\Models\Task\TaskStatus;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-21 10:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->status = fn (string $category) => TaskStatus::where('category', $category)->value('id');
});

function occurrence(TaskRecurrence $series, string $date, string $category, ?string $completedAt = null, array $extra = []): Task
{
    return Task::factory()->create([
        'company_id' => test()->company->id,
        'recurrence_id' => $series->id,
        'occurrence_date' => $date,
        'due_date' => $date,
        'task_status_id' => (test()->status)($category),
        'completed_at' => $completedAt,
        ...$extra,
    ]);
}

/*
 * Recurring tasks
 */

test('the recurring report splits occurrences into on time, late, missed, skipped and upcoming', function () {
    $source = Task::factory()->create(['company_id' => $this->company->id, 'title' => 'Weekly backup check', 'due_date' => '2026-09-28']);
    $series = TaskRecurrence::create(['source_task_id' => $source->id, 'frequency' => 'weekly', 'interval' => 1, 'timezone' => 'UTC', 'start_date' => '2026-09-28']);

    occurrence($series, '2026-10-05', 'done', '2026-10-05 09:00:00');
    occurrence($series, '2026-10-12', 'done', '2026-10-14 09:00:00');
    occurrence($series, '2026-10-19', 'todo');
    occurrence($series, '2026-10-02', 'cancelled');
    occurrence($series, '2026-10-26', 'todo');
    occurrence($series, '2026-10-09', 'todo', null, ['archived_at' => now()]);
    occurrence($series, '2026-11-02', 'todo');

    $this->getJson(route('report.show', ['report' => 'recurring', 'from' => '2026-10-01', 'to' => '2026-10-31']))
        ->assertOk()
        ->assertJsonPath('data.totals.series', 1)
        ->assertJsonPath('data.totals.total', 5)
        ->assertJsonPath('data.totals.on_time', 1)
        ->assertJsonPath('data.totals.late', 1)
        ->assertJsonPath('data.totals.missed', 1)
        ->assertJsonPath('data.totals.skipped', 1)
        ->assertJsonPath('data.totals.upcoming', 1)
        // done 2 of 4 settled occurrences; 1 of 2 done on time
        ->assertJsonPath('data.totals.completion_percent', 50)
        ->assertJsonPath('data.totals.on_time_percent', 50)
        ->assertJsonPath('data.rows.0.schedule', 'Every week')
        ->assertJsonPath('data.rows.0.last_missed', '2026-10-19');

    expect($this->get(route('report.export', ['report' => 'recurring', 'from' => '2026-10-01', 'to' => '2026-10-31']))->streamedContent())
        ->toContain('Series,Schedule,Assignee');
});

/*
 * Meetings
 */

test('the meeting report keeps meeting quality and follow-through apart', function () {
    $held = Meeting::factory()->at('2026-10-14 09:00:00', 30)->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);
    $held->participants()->update(['attendance' => 'attended']);
    $held->participants()->create(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id, 'attendance' => 'no_show']);
    $held->agendaItems()->create(['position' => 1, 'title' => 'Plan', 'duration_minutes' => 30, 'discussion' => 'Agreed the plan']);
    $held->agendaItems()->create(['position' => 2, 'title' => 'Risks', 'duration_minutes' => 15]);
    $held->decisions()->create(['statement' => 'Ship on Friday', 'decided_on' => '2026-10-14', 'status' => 'implemented']);
    $held->decisions()->create(['statement' => 'Drop the beta', 'decided_on' => '2026-10-14', 'status' => 'reversed']);
    $held->decisions()->create(['statement' => 'Hire a tester', 'decided_on' => '2026-10-14', 'status' => 'agreed']);
    MeetingMinutes::create(['meeting_id' => $held->id, 'status' => MeetingMinutes::STATUS_APPROVED, 'current_version' => 1, 'approved_version' => 1]);

    $doneTask = Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => ($this->status)('done'), 'completed_at' => '2026-10-15 12:00:00']);
    $held->actionItems()->create(['title' => 'Write notes', 'due_date' => '2026-10-16', 'task_id' => $doneTask->id]);
    $late = $held->actionItems()->create(['title' => 'Book the room', 'due_date' => '2026-10-17']);

    $later = Meeting::factory()->at('2026-10-18 09:00:00')->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);
    $later->actionItems()->create(['title' => 'Book the room', 'due_date' => '2026-10-24', 'carried_from_id' => $late->id]);
    Meeting::factory()->at('2026-10-16 09:00:00')->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id, 'status' => Meeting::STATUS_CANCELLED]);
    Meeting::factory()->at('2026-10-28 09:00:00')->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);

    $response = $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();

    $response->assertJsonPath('data.totals.scheduled', 4)
        ->assertJsonPath('data.totals.held', 2)
        ->assertJsonPath('data.totals.cancelled', 1)
        ->assertJsonPath('data.totals.upcoming', 1)
        ->assertJsonPath('data.totals.attendance_percent', 50)
        ->assertJsonPath('data.totals.no_shows', 1)
        ->assertJsonPath('data.totals.agenda_covered_percent', 50)
        ->assertJsonPath('data.totals.decisions', 3)
        ->assertJsonPath('data.totals.minutes_approved_percent', 50)
        // 45 planned agenda minutes in a 30-minute meeting
        ->assertJsonPath('data.totals.over_time', 1)
        ->assertJsonPath('data.totals.actions', 3)
        ->assertJsonPath('data.totals.actions_on_time', 1)
        ->assertJsonPath('data.totals.actions_overdue', 1)
        ->assertJsonPath('data.totals.actions_carried', 1)
        ->assertJsonPath('data.totals.decisions_implemented_percent', 50);
    expect(collect($response->json('data.rows'))->pluck('scheduled')->sum())->toBe(4);
});

test('meetings the user cannot see stay out of the meeting report', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['report.access', 'meeting.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Meeting::factory()->at('2026-10-14 09:00:00')->createdBy(createUser())->create(['company_id' => $this->company->id]);

    $this->getJson(route('report.show', ['report' => 'meetings', 'from' => '2026-10-01']))
        ->assertJsonPath('data.totals.scheduled', 0)
        ->assertJsonPath('data.totals.attendance_percent', null);
});

/*
 * Milestones
 */

test('the milestone report measures delays and slip from the first target', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'code' => 'PRJ', 'name' => 'Portal']);
    $milestone = fn (array $attributes) => ProjectMilestone::factory()->create(['project_id' => $project->id, ...$attributes]);

    $milestone(['name' => 'Design', 'due_date' => '2026-10-05', 'completed_at' => '2026-10-04 10:00:00']);
    $milestone(['name' => 'Build', 'due_date' => '2026-10-10', 'completed_at' => '2026-10-15 10:00:00']);
    $milestone(['name' => 'Beta', 'due_date' => '2026-09-25']);
    $moved = $milestone(['name' => 'Launch', 'due_date' => '2026-10-20']);
    $moved->update(['due_date' => '2026-10-30']);
    $milestone(['name' => 'Later', 'due_date' => '2026-12-01']);

    expect($moved->refresh()->original_due_date->toDateString())->toBe('2026-10-20')
        ->and($moved->reschedule_count)->toBe(1);

    $this->getJson(route('report.show', ['report' => 'milestones', 'from' => '2026-10-01', 'to' => '2026-10-31']))
        ->assertOk()
        ->assertJsonPath('data.totals.milestones', 4)
        ->assertJsonPath('data.totals.on_time', 1)
        ->assertJsonPath('data.totals.late', 1)
        ->assertJsonPath('data.totals.overdue', 1)
        ->assertJsonPath('data.totals.upcoming', 1)
        ->assertJsonPath('data.totals.on_time_percent', 50)
        ->assertJsonPath('data.totals.max_days_late', 26)
        ->assertJsonPath('data.totals.slipped', 1)
        ->assertJsonPath('data.rows.0.label', 'Beta')
        ->assertJsonPath('data.rows.0.state', 'overdue')
        ->assertJsonPath('data.rows.1.days_late', 5);
});

test('a milestone gets its first target when a date is first set', function () {
    $milestone = ProjectMilestone::factory()->create(['due_date' => null]);
    $milestone->update(['due_date' => '2026-11-01']);
    $milestone->update(['name' => 'Renamed']);

    expect($milestone->refresh()->original_due_date->toDateString())->toBe('2026-11-01')
        ->and($milestone->reschedule_count)->toBe(0);
});
