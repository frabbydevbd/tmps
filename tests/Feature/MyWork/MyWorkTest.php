<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\TimeTracking\TimeEntry;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Sunday; the week runs Saturday 17 to Friday 23 with Friday off.
    $this->travelTo('2026-10-18 10:00:00');

    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->other = Employee::factory()->create(['company_id' => $this->company->id]);
});

function myTask(array $attributes = []): Task
{
    return Task::factory()->create([
        'company_id' => test()->company->id,
        'assignee_id' => test()->employee->id,
        'task_status_id' => test()->statuses['todo'],
        'start_date' => null,
        'estimate_minutes' => 120,
        ...$attributes,
    ]);
}

function doneTask(array $attributes = []): Task
{
    return myTask(['task_status_id' => test()->statuses['done'], ...$attributes]);
}

test('open assigned tasks are grouped by when they are due', function () {
    $overdue = myTask(['due_date' => '2026-10-15']);
    $today = myTask(['due_date' => '2026-10-18']);
    $week = myTask(['due_date' => '2026-10-22']);
    $later = myTask(['due_date' => '2026-11-10']);
    $undated = myTask(['due_date' => null]);
    doneTask(['due_date' => '2026-10-18']);
    myTask(['assignee_id' => $this->other->id, 'due_date' => '2026-10-18']);

    TimeEntry::factory()->create(['employee_id' => $this->other->id, 'task_id' => $today->id, 'minutes' => 45]);

    $response = $this->getJson(route('my-work.tasks'))->assertOk();
    $groups = collect($response->json('data.groups'))->keyBy('key');

    expect($response->json('data.total'))->toBe(5)
        ->and($groups->keys()->all())->toBe(['due:overdue', 'due:today', 'due:week', 'due:later', 'due:none'])
        ->and($groups['due:overdue']['tasks'][0]['id'])->toBe($overdue->id)
        ->and($groups['due:today']['tasks'][0]['id'])->toBe($today->id)
        ->and($groups['due:today']['tasks'][0]['logged_minutes'])->toBe(45)
        ->and($groups['due:today']['estimate_minutes'])->toBe(120)
        ->and($groups['due:week']['tasks'][0]['id'])->toBe($week->id)
        ->and($groups['due:later']['tasks'][0]['id'])->toBe($later->id)
        ->and($groups['due:none']['tasks'][0]['id'])->toBe($undated->id);
});

test('tasks can be grouped by project and filtered by involvement', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'name' => 'Payroll revamp']);
    myTask(['project_id' => $project->id]);
    myTask();
    $followed = myTask(['assignee_id' => $this->other->id]);
    $followed->followers()->attach($this->employee->id);

    $groups = collect($this->getJson(route('my-work.tasks', ['group_by' => 'project']))->json('data.groups'));
    expect($groups->pluck('label')->sort()->values()->all())->toBe(['No project', 'Payroll revamp']);

    $following = $this->getJson(route('my-work.tasks', ['involvement' => 'following']))->assertOk();
    expect($following->json('data.total'))->toBe(1)
        ->and($following->json('data.groups.0.tasks.0.id'))->toBe($followed->id);

    $this->getJson(route('my-work.tasks', ['involvement' => 'everything']))->assertUnprocessable();
});

test('the overview counts work and lists the person\'s projects as goals', function () {
    myTask(['due_date' => '2026-10-15']);
    myTask(['due_date' => '2026-10-18']);
    doneTask(['completed_at' => '2026-10-17 12:00:00']);

    $managed = Project::factory()->create([
        'company_id' => $this->company->id,
        'manager_id' => $this->employee->id,
        'status' => Project::STATUS_ACTIVE,
        'planned_end_date' => '2026-12-31',
    ]);
    myTask(['project_id' => $managed->id, 'due_date' => '2026-10-25']);
    doneTask(['project_id' => $managed->id]);

    $joined = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->other->id, 'planned_end_date' => '2026-10-10']);
    $joined->members()->attach($this->employee->id);
    Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->other->id]);

    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-10-18', 'minutes' => 90]);
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-10-17', 'minutes' => 60]);

    $data = $this->getJson(route('my-work.overview'))->assertOk()->json('data');
    $goals = collect($data['goals'])->keyBy('id');

    expect($data['employee']['id'])->toBe($this->employee->id)
        ->and($data['counts']['assigned'])->toBe(3)
        ->and($data['counts']['overdue'])->toBe(1)
        ->and($data['counts']['due_today'])->toBe(1)
        ->and($data['counts']['completed_this_week'])->toBe(1)
        ->and($data['today']['logged_minutes'])->toBe(90)
        ->and($data['today']['capacity_minutes'])->toBe(480)
        ->and($data['week']['from'])->toBe('2026-10-17')
        ->and($data['week']['logged_minutes'])->toBe(150)
        ->and($data['week']['capacity_minutes'])->toBe(6 * 480)
        ->and($goals->keys()->sort()->values()->all())->toBe(collect([$managed->id, $joined->id])->sort()->values()->all())
        ->and($goals[$managed->id]['role'])->toBe('manager')
        ->and($goals[$managed->id]['task_stats']['percent'])->toBe(50)
        ->and($goals[$managed->id]['task_stats']['blocked'])->toBe(0)
        ->and($goals[$managed->id]['my_open_tasks'])->toBe(1)
        ->and($goals[$joined->id]['role'])->toBe('member')
        ->and($goals[$joined->id]['planned_end_date'])->toBe('2026-10-10');
});

test('the timesheet shows a week of logged time against capacity and plan', function () {
    $task = myTask(['estimate_minutes' => 600, 'start_date' => '2026-10-17', 'due_date' => '2026-10-22']);
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $task->id, 'work_date' => '2026-10-17', 'minutes' => 120, 'is_billable' => true]);
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $task->id, 'work_date' => '2026-10-18', 'minutes' => 60, 'is_billable' => false]);
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $task->id, 'work_date' => '2026-10-10', 'minutes' => 30]);
    TimeEntry::factory()->create(['employee_id' => $this->other->id, 'task_id' => $task->id, 'work_date' => '2026-10-18', 'minutes' => 15]);

    $data = $this->getJson(route('my-work.timesheet', ['from' => '2026-10-20']))->assertOk()->json('data');
    $days = collect($data['days'])->keyBy('date');

    expect($data['window'])->toBe(['from' => '2026-10-17', 'to' => '2026-10-23'])
        ->and($data['days'])->toHaveCount(7)
        ->and($data['totals']['logged_minutes'])->toBe(180)
        ->and($data['totals']['billable_minutes'])->toBe(120)
        ->and($data['totals']['non_billable_minutes'])->toBe(60)
        ->and($data['totals']['capacity_minutes'])->toBe(6 * 480)
        ->and($data['totals']['planned_minutes'])->toBe(600)
        ->and($days['2026-10-17']['logged_minutes'])->toBe(120)
        ->and($days['2026-10-17']['entries'])->toHaveCount(1)
        ->and($days['2026-10-23']['working'])->toBeFalse()
        ->and($data['tasks'][0]['week_minutes'])->toBe(180)
        ->and($data['tasks'][0]['my_minutes'])->toBe(210)
        ->and($data['tasks'][0]['total_minutes'])->toBe(225)
        ->and($data['tasks'][0]['estimate_minutes'])->toBe(600);
});

test('the history groups completed work, logged time and own activity by day', function () {
    $onTime = doneTask(['due_date' => '2026-10-20', 'completed_at' => '2026-10-16 15:00:00']);
    $late = doneTask(['due_date' => '2026-10-10', 'completed_at' => '2026-10-16 09:00:00']);
    doneTask(['completed_at' => '2026-09-01 09:00:00']);
    doneTask(['assignee_id' => $this->other->id, 'completed_at' => '2026-10-16 09:00:00']);

    $task = myTask();
    $task->activities()->create(['user_id' => $this->user->id, 'event' => 'updated', 'created_at' => '2026-10-18 09:00:00']);
    $task->activities()->create(['user_id' => null, 'event' => 'updated', 'created_at' => '2026-10-18 09:30:00']);
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $task->id, 'work_date' => '2026-10-14', 'minutes' => 240]);

    $data = $this->getJson(route('my-work.history'))->assertOk()->json('data');
    $days = collect($data['days'])->keyBy('date');

    expect($data['window'])->toBe(['from' => '2026-10-05', 'to' => '2026-10-18'])
        ->and(array_keys($days->all()))->toBe(['2026-10-18', '2026-10-16', '2026-10-14'])
        ->and(collect($days['2026-10-16']['completed'])->pluck('id')->all())->toBe([$onTime->id, $late->id])
        ->and($days['2026-10-16']['completed'][1]['on_time'])->toBeFalse()
        ->and($days['2026-10-18']['activities'])->toHaveCount(1)
        ->and($days['2026-10-14']['logged_minutes'])->toBe(240)
        ->and($data['totals']['completed'])->toBe(2)
        ->and($data['totals']['on_time_percent'])->toBe(50)
        ->and($data['totals']['logged_minutes'])->toBe(240);

    $this->getJson(route('my-work.history', ['from' => '2026-01-01', 'to' => '2026-10-18']))->assertUnprocessable();
});

test('my work needs a linked employee and task access', function () {
    $user = createUser();
    $user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
    Passport::actingAs($user);
    $this->getJson(route('my-work.overview'))->assertForbidden();

    Passport::actingAs($this->user);
    $this->user->role->permissions()->sync([]);
    cache()->forget("role:{$this->user->role_id}:permissions");
    $this->getJson(route('my-work.tasks'))->assertForbidden();
});
