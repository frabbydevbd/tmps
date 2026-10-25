<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\DepartmentSuperior;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-21 10:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);
    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'code' => 'PRJ', 'name' => 'Portal']);

    $this->manager = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Manager', 'last_name' => 'One']);
    $this->user = createUser(['employee_id' => $this->manager->id]);
    reportPermissions($this->user, ['report.access', 'timesheet.approve', 'task.access', 'all.task.access']);
    DepartmentSuperior::create(['department_id' => $this->department->id, 'employee_id' => $this->manager->id, 'type' => 1, 'is_active' => true]);
    getMyDepartmentIds($this->manager->id, true);
    Passport::actingAs($this->user);

    $this->member = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'first_name' => 'Member', 'last_name' => 'Two']);
    $this->outsider = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Outsider', 'last_name' => 'Three']);
    $this->task = Task::factory()->create(['company_id' => $this->company->id, 'project_id' => $this->project->id, 'estimate_minutes' => 120, 'assignee_id' => $this->member->id]);
});

function reportPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function entry(Employee $employee, Task $task, string $date, int $minutes, bool $billable = true): TimeEntry
{
    return TimeEntry::factory()->create([
        'employee_id' => $employee->id, 'task_id' => $task->id, 'project_id' => $task->project_id,
        'work_date' => $date, 'minutes' => $minutes, 'is_billable' => $billable,
    ]);
}

test('the time report adds up own and supervised time only, in the period', function () {
    entry($this->member, $this->task, '2026-10-05', 90);
    entry($this->member, $this->task, '2026-10-06', 30, false);
    entry($this->manager, $this->task, '2026-10-07', 60);
    entry($this->outsider, $this->task, '2026-10-07', 600);
    entry($this->member, $this->task, '2026-09-30', 600);

    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-01', 'to' => '2026-10-21']))
        ->assertOk()
        ->assertJsonPath('data.totals.minutes', 180)
        ->assertJsonPath('data.totals.billable_minutes', 150)
        ->assertJsonPath('data.totals.billable_percent', 83)
        ->assertJsonPath('data.totals.people', 2)
        ->assertJsonPath('data.rows.0.label', 'Member Two')
        ->assertJsonPath('data.rows.0.minutes', 120)
        ->assertJsonCount(2, 'data.rows');

    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-01', 'group_by' => 'day']))
        ->assertJsonPath('data.rows.0.key', '2026-10-05')
        ->assertJsonCount(3, 'data.rows');

    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-01', 'group_by' => 'project']))
        ->assertJsonPath('data.rows.0.label', 'PRJ · Portal');
});

test('all-timesheet access widens the time report to the company', function () {
    entry($this->outsider, $this->task, '2026-10-07', 600);
    entry(Employee::factory()->create(), $this->task, '2026-10-07', 45);

    reportPermissions($this->user, ['report.access', 'all.timesheet.access', 'task.access', 'all.task.access']);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);

    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-01']))
        ->assertJsonPath('data.totals.minutes', 600);
});

test('time on tasks the viewer cannot open is left out', function () {
    reportPermissions($this->user, ['report.access', 'timesheet.approve', 'task.access']);
    $hidden = Task::factory()->createdBy(createUser())->create(['company_id' => Company::factory()->create()->id]);
    entry($this->member, $hidden, '2026-10-07', 300);

    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-01']))
        ->assertJsonPath('data.totals.minutes', 0);
});

test('the task report counts status, overdue, blocked and on-time completion', function () {
    $done = TaskStatus::where('category', TaskStatus::CATEGORY_DONE)->value('id');
    Task::factory()->create(['company_id' => $this->company->id, 'project_id' => $this->project->id, 'due_date' => '2026-10-10']);
    Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => $done, 'due_date' => '2026-10-15', 'completed_at' => '2026-10-14 12:00:00']);
    Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => $done, 'due_date' => '2026-10-15', 'completed_at' => '2026-10-18 12:00:00']);
    $blocker = Task::factory()->create(['company_id' => $this->company->id]);
    $this->task->blockedBy()->attach($blocker->id, ['created_by' => $this->user->id]);
    Task::factory()->archived()->create(['company_id' => $this->company->id]);

    $this->getJson(route('report.show', ['report' => 'tasks', 'from' => '2026-10-01']))
        ->assertOk()
        ->assertJsonPath('data.totals.tasks', 5)
        ->assertJsonPath('data.totals.open', 3)
        ->assertJsonPath('data.totals.overdue', 1)
        ->assertJsonPath('data.totals.blocked', 1)
        ->assertJsonPath('data.totals.completed', 2)
        ->assertJsonPath('data.totals.on_time_percent', 50)
        ->assertJsonPath('data.rows.0.label', 'PRJ · Portal')
        ->assertJsonPath('data.rows.0.overdue', 1);
});

test('the estimate report compares logged time with the estimate', function () {
    entry($this->member, $this->task, '2026-10-05', 180);
    $noEstimate = Task::factory()->create(['company_id' => $this->company->id, 'estimate_minutes' => null]);
    entry($this->member, $noEstimate, '2026-10-05', 60);

    $this->getJson(route('report.show', ['report' => 'estimates', 'from' => '2026-10-01']))
        ->assertOk()
        ->assertJsonPath('data.totals.tasks', 2)
        ->assertJsonPath('data.totals.estimated_tasks', 1)
        ->assertJsonPath('data.totals.over_estimate', 1)
        ->assertJsonPath('data.totals.variance_percent', 50)
        ->assertJsonPath('data.rows.0.variance_minutes', 60);
});

test('reports export as CSV with the same scope and safe cells', function () {
    $this->outsider->update(['first_name' => '=HYPERLINK("x")']);
    entry($this->member, $this->task, '2026-10-05', 90);
    entry($this->outsider, $this->task, '2026-10-05', 600);

    $response = $this->get(route('report.export', ['report' => 'time', 'from' => '2026-10-01', 'to' => '2026-10-21']))->assertOk();
    $csv = $response->streamedContent();

    expect($response->headers->get('content-disposition'))->toContain('report-time-2026-10-01-to-2026-10-21.csv')
        ->and($csv)->toContain('"Member Two",1.5,1.5,1,1')
        ->and($csv)->not->toContain('HYPERLINK');

    reportPermissions($this->user, ['report.access', 'all.timesheet.access', 'task.access', 'all.task.access']);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    getMyCompanyIds($this->user->id, true);
    expect($this->get(route('report.export', ['report' => 'time', 'from' => '2026-10-01']))->streamedContent())->toContain("'=HYPERLINK");
});

test('reports need their permission and a valid period', function () {
    $this->getJson(route('report.show', ['report' => 'time', 'from' => '2026-10-10', 'to' => '2026-10-01']))->assertJsonValidationErrors('to');
    $this->getJson('/api/v1/reports/salaries')->assertNotFound();

    reportPermissions($this->user, ['task.access']);
    $this->getJson(route('report.show', ['report' => 'time']))->assertForbidden();
    $this->get(route('report.export', ['report' => 'tasks']))->assertForbidden();
});
