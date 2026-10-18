<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Models\Workload\EmployeeCapacity;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Sunday; the default week runs Saturday 17 to Friday 23 with Friday off.
    $this->travelTo('2026-10-18 10:00:00');

    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->person = Employee::factory()->create(['company_id' => $this->company->id, 'name' => 'Rahim']);
});

function workloadTask(Employee $assignee, array $attributes = []): Task
{
    return Task::factory()->create([
        'company_id' => test()->company->id,
        'assignee_id' => $assignee->id,
        'task_status_id' => test()->statuses['todo'],
        'estimate_minutes' => 600,
        'start_date' => '2026-10-17',
        'due_date' => '2026-10-23',
        ...$attributes,
    ]);
}

function limitWorkloadUser(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function workloadRow(array $response, int $employeeId): array
{
    return collect($response['data'])->firstWhere('employee.id', $employeeId);
}

test('workload defaults to the current Saturday-to-Friday week and default capacity', function () {
    $response = $this->getJson(route('workload.index'))->assertOk();
    $row = workloadRow($response->json(), $this->person->id);

    expect($response->json('window.from'))->toBe('2026-10-17')
        ->and($response->json('window.to'))->toBe('2026-10-23')
        ->and($row['capacity_minutes'])->toBe(6 * 480)
        ->and($row['assigned_minutes'])->toBe(0)
        ->and($row['status'])->toBe('available')
        ->and($row['schedule']['is_default'])->toBeTrue()
        ->and(collect($row['days'])->firstWhere('date', '2026-10-23')['working'])->toBeFalse();
});

test('an estimate is spread over the working days between start and due date', function () {
    workloadTask($this->person);

    $row = workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id);
    $days = collect($row['days'])->keyBy('date');

    expect($row['assigned_minutes'])->toBe(600)
        ->and($row['task_count'])->toBe(1)
        ->and($days['2026-10-17']['assigned_minutes'])->toBe(100)
        ->and($days['2026-10-23']['assigned_minutes'])->toBe(0)
        ->and($row['load_percent'])->toBe(21);
});

test('only the part of a long task inside the window counts', function () {
    // Twelve working days, six of them in this week.
    workloadTask($this->person, ['estimate_minutes' => 1200, 'due_date' => '2026-10-29']);

    $row = workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id);

    expect($row['assigned_minutes'])->toBe(600);
});

test('overdue open work is placed on today', function () {
    workloadTask($this->person, ['estimate_minutes' => 300, 'start_date' => '2026-10-05', 'due_date' => '2026-10-10']);

    $row = workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id);

    expect($row['overdue_count'])->toBe(1)
        ->and(collect($row['days'])->firstWhere('date', '2026-10-18')['assigned_minutes'])->toBe(300);
});

test('closed, archived, undated and unestimated tasks are reported separately', function () {
    workloadTask($this->person, ['task_status_id' => $this->statuses['done']]);
    workloadTask($this->person, ['archived_at' => now()]);
    workloadTask($this->person, ['start_date' => null, 'due_date' => null, 'estimate_minutes' => 240]);
    workloadTask($this->person, ['estimate_minutes' => null]);

    $row = workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id);

    expect($row['assigned_minutes'])->toBe(0)
        ->and($row['task_count'])->toBe(1)
        ->and($row['unestimated_count'])->toBe(1)
        ->and($row['undated'])->toBe(['count' => 1, 'minutes' => 240]);
});

test('capacity follows the record effective on each day', function () {
    EmployeeCapacity::factory()->create([
        'employee_id' => $this->person->id,
        'effective_from' => '2026-10-20',
        'daily_minutes' => 240,
        'working_days' => [6, 7, 1, 2, 3, 4],
    ]);

    $row = workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id);

    // Sat-Mon at the default 480, Tue-Thu at 240.
    expect($row['capacity_minutes'])->toBe(3 * 480 + 3 * 240)
        ->and($row['schedule']['is_default'])->toBeTrue();
});

test('people are marked busy or over capacity and sorted by load', function () {
    $busy = Employee::factory()->create(['company_id' => $this->company->id]);
    workloadTask($this->person, ['estimate_minutes' => 3000]);
    workloadTask($busy, ['estimate_minutes' => 2600]);

    $response = $this->getJson(route('workload.index'))->assertOk();
    $ids = collect($response->json('data'))->pluck('employee.id')->all();

    expect(workloadRow($response->json(), $this->person->id)['status'])->toBe('over')
        ->and(workloadRow($response->json(), $this->person->id)['available_minutes'])->toBe(2880 - 3000)
        ->and(workloadRow($response->json(), $busy->id)['status'])->toBe('busy')
        ->and(array_slice($ids, 0, 2))->toBe([$this->person->id, $busy->id])
        ->and($response->json('totals.over_count'))->toBe(1);

    $this->getJson(route('workload.index', ['status' => ['over']]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.employee.id', $this->person->id);
});

test('a custom window is used and limited in length', function () {
    workloadTask($this->person);

    $row = workloadRow($this->getJson(route('workload.index', ['from' => '2026-10-17', 'to' => '2026-10-19']))->json(), $this->person->id);
    expect($row['capacity_minutes'])->toBe(3 * 480)
        ->and($row['assigned_minutes'])->toBe(300);

    $this->getJson(route('workload.index', ['from' => '2026-10-01', 'to' => '2026-12-31']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

test('project allocation names only projects the user can see', function () {
    limitWorkloadUser($this->user, ['workload.access', 'task.access', 'all.task.access', 'all.company.access', 'all.branch.access']);
    $visible = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $hidden = Project::factory()->create(['company_id' => $this->company->id]);
    $hidden->forceFill(['created_by' => createUser()->id])->saveQuietly();
    workloadTask($this->person, ['project_id' => $visible->id, 'estimate_minutes' => 600]);
    workloadTask($this->person, ['project_id' => $hidden->id, 'estimate_minutes' => 300]);
    workloadTask($this->person, ['estimate_minutes' => 60]);

    $projects = collect(workloadRow($this->getJson(route('workload.index'))->json(), $this->person->id)['projects']);

    expect($projects->pluck('kind')->all())->toBe(['project', 'restricted', 'none'])
        ->and($projects[0]['name'])->toBe($visible->name)
        ->and($projects[1]['name'])->toBeNull()
        ->and($projects->sum('minutes'))->toBe(960);
});

test('without all task access only the user and people they supervise are shown', function () {
    limitWorkloadUser($this->user, ['workload.access', 'task.access', 'all.company.access', 'all.branch.access']);
    $department = Department::factory()->create(['company_id' => $this->company->id]);
    DB::table('department_superiors')->insert(['department_id' => $department->id, 'employee_id' => $this->employee->id, 'type' => 1, 'is_active' => true]);
    $report = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $department->id]);

    $ids = collect($this->getJson(route('workload.index'))->assertOk()->json('data'))->pluck('employee.id')->sort()->values()->all();

    expect($ids)->toBe(collect([$this->employee->id, $report->id])->sort()->values()->all());
});

test('unassigned open work in the window is totalled', function () {
    workloadTask($this->person, ['assignee_id' => null, 'estimate_minutes' => 120]);
    workloadTask($this->person, ['assignee_id' => null, 'estimate_minutes' => 120, 'start_date' => '2026-11-01', 'due_date' => '2026-11-02']);

    $this->getJson(route('workload.index'))
        ->assertOk()
        ->assertJsonPath('totals.unassigned_count', 1)
        ->assertJsonPath('totals.unassigned_minutes', 120);
});

test('team workload requires the workload access permission', function () {
    limitWorkloadUser($this->user, ['task.access']);

    $this->getJson(route('workload.index'))->assertForbidden();
});

test('assignable employees can include their workload', function () {
    workloadTask($this->person, ['estimate_minutes' => 3000]);

    $response = $this->getJson(route('task.assignable-employees', ['with_workload' => 1]))->assertOk();
    $person = collect($response->json('data'))->firstWhere('id', $this->person->id);

    expect($person['workload']['status'])->toBe('over')
        ->and($person['workload']['assigned_minutes'])->toBe(3000);

    $plain = collect($this->getJson(route('task.assignable-employees'))->json('data'))->firstWhere('id', $this->person->id);
    expect($plain)->not->toHaveKey('workload');
});
