<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\DepartmentSuperior;
use App\Models\Organization\Team;
use App\Models\Task\Task;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create(['name' => 'Acme']);
    $this->department = Department::factory()->create(['company_id' => $this->company->id, 'name' => 'Engineering']);
    $this->team = Team::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Platform']);

    $this->user = viewUser(['department_id' => $this->department->id, 'team_id' => $this->team->id], ['task.access', 'task-view.share']);
    $this->colleague = viewUser(['department_id' => $this->department->id], ['task.access']);
    $this->outsider = viewUser([], ['task.access']);
    Passport::actingAs($this->user);
});

function viewUser(array $employee, array $slugs): User
{
    $user = createUser(['employee_id' => Employee::factory()->create(['company_id' => test()->company->id, ...$employee])->id]);
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");

    return $user;
}

function shareView(array $attributes = [])
{
    return test()->postJson(route('task-saved-view.store'), [
        'name' => 'Engineering overdue',
        'layout' => 'table',
        'filters' => ['overdue' => 1],
        'columns' => ['status', 'assignee', 'due_date'],
        'audience' => 'department',
        'audience_id' => test()->department->id,
        ...$attributes,
    ]);
}

test('a view shared with a department reaches its members only, read-only', function () {
    $id = shareView()->assertCreated()->assertJsonPath('data.columns', ['status', 'assignee', 'due_date'])->json('data.id');

    Passport::actingAs($this->colleague);
    $this->getJson(route('task-saved-view.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_mine', false)
        ->assertJsonPath('data.0.owner.id', $this->user->id)
        ->assertJsonPath('data.0.audience.name', 'Engineering');
    $this->putJson(route('task-saved-view.update', $id), ['name' => 'Taken', 'layout' => 'list'])->assertNotFound();
    $this->deleteJson(route('task-saved-view.destroy', $id))->assertNotFound();

    Passport::actingAs($this->outsider);
    $this->getJson(route('task-saved-view.index'))->assertJsonCount(0, 'data');
});

test('team and company sharing follow the viewer\'s own units', function () {
    shareView(['name' => 'Platform board', 'audience' => 'team', 'audience_id' => $this->team->id])->assertCreated();
    shareView(['name' => 'Everyone', 'audience' => 'company', 'audience_id' => $this->company->id])->assertCreated();

    Passport::actingAs($this->colleague);
    $this->getJson(route('task-saved-view.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Everyone');

    Passport::actingAs($this->outsider);
    $this->getJson(route('task-saved-view.index'))->assertJsonCount(1, 'data');
});

test('sharing needs the permission and an audience the user belongs to or leads', function () {
    $elsewhere = Department::factory()->create(['company_id' => $this->company->id]);
    shareView(['audience_id' => $elsewhere->id])->assertJsonValidationErrors('audience_id');

    $led = Department::factory()->create(['company_id' => $this->company->id, 'name' => 'Support']);
    DepartmentSuperior::create(['department_id' => $led->id, 'employee_id' => $this->user->employee_id, 'type' => 1, 'is_active' => true]);
    getMyDepartmentIds($this->user->employee_id, true);
    $this->getJson(route('task-saved-view.audiences'))->assertOk()->assertJsonCount(4, 'data');
    shareView(['name' => 'Support queue', 'audience_id' => $led->id])->assertCreated();

    Passport::actingAs($this->colleague);
    $this->getJson(route('task-saved-view.audiences'))->assertJsonCount(0, 'data');
    shareView()->assertForbidden();
    $this->postJson(route('task-saved-view.store'), ['name' => 'Mine', 'layout' => 'calendar'])->assertCreated()->assertJsonPath('data.audience', null);
});

test('updating a shared view keeps its audience unless it is changed', function () {
    $id = shareView()->json('data.id');

    $this->putJson(route('task-saved-view.update', $id), ['name' => 'Engineering overdue', 'layout' => 'list', 'filters' => ['priority' => 4]])
        ->assertOk()
        ->assertJsonPath('data.audience.type', 'department');
    $this->putJson(route('task-saved-view.update', $id), ['name' => 'Engineering overdue', 'layout' => 'list', 'audience' => null])
        ->assertOk()
        ->assertJsonPath('data.audience', null);

    Passport::actingAs($this->colleague);
    $this->getJson(route('task-saved-view.index'))->assertJsonCount(0, 'data');
});

test('table columns must be known', function () {
    $this->postJson(route('task-saved-view.store'), ['name' => 'Odd', 'layout' => 'table', 'columns' => ['salary']])
        ->assertJsonValidationErrors('columns.0');
});

test('the task list sorts by estimate and returns the reviewer', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'all.task.access', 'all.company.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $reviewer = Employee::factory()->create(['company_id' => $this->company->id]);
    Task::factory()->create(['company_id' => $this->company->id, 'estimate_minutes' => 600, 'reviewer_id' => $reviewer->id]);
    Task::factory()->create(['company_id' => $this->company->id, 'estimate_minutes' => 60]);

    $this->getJson(route('task.index', ['sort_by' => 'estimate_minutes', 'sort_direction' => 'desc']))
        ->assertOk()
        ->assertJsonPath('data.0.estimate_minutes', 600)
        ->assertJsonPath('data.0.reviewer.id', $reviewer->id);
});
