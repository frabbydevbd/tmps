<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\DepartmentSuperior;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use App\Models\TimeTracking\Timesheet;
use App\Models\TimeTracking\TimeTimer;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Saturday 17 Oct 2026 starts the week (config workload.week_starts_on = 6).
    $this->travelTo('2026-10-21 10:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    timePermissions($this->user, ['time-entry.access', 'time-entry.create', 'time-entry.edit', 'time-entry.destroy', 'task.access']);
    Passport::actingAs($this->user);

    $this->manager = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->managerUser = createUser(['employee_id' => $this->manager->id]);
    timePermissions($this->managerUser, ['time-entry.access', 'timesheet.approve', 'task.access']);
    DepartmentSuperior::create(['department_id' => $this->department->id, 'employee_id' => $this->manager->id, 'type' => 1, 'is_active' => true]);
    getMyDepartmentIds($this->manager->id, true);

    $this->task = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
});

function timePermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function logMinutes(string $date, int $minutes = 60)
{
    return test()->postJson(route('time-entry.store'), ['task_id' => test()->task->id, 'work_date' => $date, 'minutes' => $minutes]);
}

/*
 * Timer
 */

test('a timer starts once, pauses, resumes and logs rounded time on stop', function () {
    $this->postJson(route('timer.start'), ['task_id' => $this->task->id, 'description' => 'Fixing bug'])
        ->assertOk()
        ->assertJsonPath('data.is_running', true)
        ->assertJsonPath('data.task.id', $this->task->id);

    // Starting the same task again is harmless; another task is refused.
    $this->postJson(route('timer.start'), ['task_id' => $this->task->id])->assertOk();
    $other = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
    $this->postJson(route('timer.start'), ['task_id' => $other->id])->assertStatus(409);
    expect(TimeTimer::count())->toBe(1);

    $this->travel(20)->minutes();
    $this->postJson(route('timer.pause'))->assertOk()->assertJsonPath('data.is_running', false)->assertJsonPath('data.seconds', 1200);
    $this->travel(2)->hours();
    $this->getJson(route('timer.show'))->assertJsonPath('data.seconds', 1200);
    $this->postJson(route('timer.resume'))->assertOk();
    $this->travel(310)->seconds();

    $this->postJson(route('timer.stop'))
        ->assertOk()
        ->assertJsonPath('data.entry.minutes', 26)
        ->assertJsonPath('data.entry.description', 'Fixing bug');

    expect(TimeTimer::count())->toBe(0)
        ->and(TimeEntry::first()->work_date->toDateString())->toBe('2026-10-21')
        ->and($this->task->activities()->where('event', 'time_logged')->exists())->toBeTrue();
});

test('under a minute logs nothing and a timer can be discarded', function () {
    $this->postJson(route('timer.start'), ['task_id' => $this->task->id])->assertOk();
    $this->travel(30)->seconds();
    $this->postJson(route('timer.stop'))->assertOk()->assertJsonPath('data.entry', null);

    $this->postJson(route('timer.start'), ['task_id' => $this->task->id])->assertOk();
    $this->deleteJson(route('timer.discard'))->assertOk();
    $this->getJson(route('timer.show'))->assertJsonPath('data', null);
    $this->postJson(route('timer.stop'))->assertNotFound();
});

test('timers follow rounding and the day they started in the given timezone', function () {
    config(['time_tracking.timer_round_to_minutes' => 15]);
    $this->travelTo('2026-10-21 23:50:00');
    $this->postJson(route('timer.start'), ['task_id' => $this->task->id])->assertOk();
    $this->travel(16)->minutes();

    $this->postJson(route('timer.stop'), ['timezone' => 'Asia/Dhaka'])
        ->assertOk()
        ->assertJsonPath('data.entry.minutes', 30)
        // 23:50 UTC is already the 22nd in Dhaka.
        ->assertJsonPath('data.entry.work_date', '2026-10-22');
});

test('people cannot time tasks they cannot see', function () {
    $hidden = Task::factory()->createdBy(createUser())->create();

    $this->postJson(route('timer.start'), ['task_id' => $hidden->id])->assertJsonValidationErrors('task_id');
});

/*
 * Timesheets
 */

test('a submitted week is locked until it is sent back', function () {
    logMinutes('2026-10-18', 120)->assertCreated();
    logMinutes('2026-10-20', 60)->assertCreated();

    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-19'])
        ->assertOk()
        ->assertJsonPath('data.week_start', '2026-10-17')
        ->assertJsonPath('data.status.value', 'submitted')
        ->assertJsonPath('data.submitted_minutes', 180);

    logMinutes('2026-10-19')->assertJsonValidationErrors('work_date');
    $entry = TimeEntry::first();
    $this->patchJson(route('time-entry.update', $entry->id), ['minutes' => 10])->assertJsonValidationErrors('work_date');
    $this->deleteJson(route('time-entry.destroy', $entry->id))->assertJsonValidationErrors('work_date');
    // Another week is still open.
    logMinutes('2026-10-16')->assertCreated();

    $sheet = Timesheet::first();
    Passport::actingAs($this->managerUser);
    $this->postJson(route('timesheet.reject', $sheet->id), [])->assertJsonValidationErrors('note');
    $this->postJson(route('timesheet.reject', $sheet->id), ['note' => 'Tuesday looks short'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'rejected');

    Passport::actingAs($this->user);
    logMinutes('2026-10-20', 30)->assertCreated();
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-17'])->assertJsonPath('data.submitted_minutes', 210);

    Passport::actingAs($this->managerUser);
    $this->postJson(route('timesheet.approve', $sheet->id))->assertOk()->assertJsonPath('data.status.value', 'approved');
    $this->getJson(route('timesheet.show', $sheet->id))
        ->assertJsonPath('data.history.0.event', 'approved')
        ->assertJsonCount(4, 'data.history');
});

test('approvers reopen approved weeks for corrections with a reason', function () {
    logMinutes('2026-10-18')->assertCreated();
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-17'])->assertOk();
    $sheet = Timesheet::first();
    Passport::actingAs($this->managerUser);
    $this->postJson(route('timesheet.approve', $sheet->id))->assertOk();

    $this->postJson(route('timesheet.reopen', $sheet->id), ['note' => 'Client moved the hours'])->assertOk()->assertJsonPath('data.status.value', 'draft');

    Passport::actingAs($this->user);
    logMinutes('2026-10-18', 30)->assertCreated();
});

test('only approvers in scope see and decide, and nobody approves their own week', function () {
    logMinutes('2026-10-18')->assertCreated();
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-17'])->assertOk();
    $sheet = Timesheet::first();

    // The owner can look but not approve.
    $this->getJson(route('timesheet.show', $sheet->id))->assertOk()->assertJsonPath('data.abilities.approve', false);
    $this->postJson(route('timesheet.approve', $sheet->id))->assertForbidden();

    $stranger = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    timePermissions($stranger, ['time-entry.access', 'timesheet.approve']);
    Passport::actingAs($stranger);
    $this->getJson(route('timesheet.approvals'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(route('timesheet.show', $sheet->id))->assertNotFound();
    $this->postJson(route('timesheet.approve', $sheet->id))->assertForbidden();

    Passport::actingAs($this->managerUser);
    $this->getJson(route('timesheet.approvals'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.total_minutes', 60);
});

test('a week can be taken back before a decision; empty and future weeks cannot be sent', function () {
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-17'])->assertUnprocessable();
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-11-07'])->assertUnprocessable();

    logMinutes('2026-10-18')->assertCreated();
    $this->postJson(route('timesheet.submit'), ['week_start' => '2026-10-17'])->assertOk();
    $this->postJson(route('timesheet.withdraw'), ['week_start' => '2026-10-17'])->assertOk()->assertJsonPath('data.status.value', 'draft');
    logMinutes('2026-10-19')->assertCreated();
});

/*
 * Locked periods
 */

test('time up to a company lock date cannot change and the lock has a history', function () {
    logMinutes('2026-10-10')->assertCreated();
    timePermissions($this->user, ['time-entry.access', 'time-entry.create', 'time-entry.edit', 'time-entry.destroy', 'task.access', 'timesheet.lock', 'all.company.access']);

    $this->postJson(route('time-lock.store'), ['company_id' => $this->company->id, 'locked_until' => '2026-10-15', 'reason' => 'September payroll closed'])
        ->assertOk();
    $this->postJson(route('time-lock.store'), ['company_id' => $this->company->id, 'locked_until' => '2026-10-30'])->assertJsonValidationErrors('locked_until');

    logMinutes('2026-10-12')->assertJsonValidationErrors(['work_date' => 'Time up to 15 Oct 2026 is locked.']);
    $this->deleteJson(route('time-entry.destroy', TimeEntry::first()->id))->assertJsonValidationErrors('work_date');
    logMinutes('2026-10-16')->assertCreated();
    $this->getJson(route('timesheet.mine', ['week' => '2026-10-12']))->assertJsonPath('data.locked_until', '2026-10-15');

    $this->postJson(route('time-lock.store'), ['company_id' => $this->company->id, 'locked_until' => null, 'reason' => 'Correction'])->assertOk()
        ->assertJsonPath('data.0.locked_until', null)
        ->assertJsonCount(2, 'data.0.history');
    logMinutes('2026-10-12')->assertCreated();
});

test('locking needs its permission and access to the company', function () {
    $this->getJson(route('time-lock.index'))->assertForbidden();

    timePermissions($this->user, ['timesheet.lock']);
    $this->postJson(route('time-lock.store'), ['company_id' => Company::factory()->create()->id, 'locked_until' => '2026-10-01'])->assertForbidden();
});
