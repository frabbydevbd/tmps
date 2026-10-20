<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-18 10:00:00');

    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->task = Task::factory()->create([
        'company_id' => $this->company->id,
        'assignee_id' => $this->employee->id,
    ]);
});

function logTime(array $attributes = []): TestResponse
{
    return test()->postJson(route('time-entry.store'), [
        'task_id' => test()->task->id,
        'work_date' => '2026-10-18',
        'minutes' => 90,
        'is_billable' => true,
        'description' => 'Wrote the migration',
        ...$attributes,
    ]);
}

test('a person can log time on their task', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id]);
    $this->task->update(['project_id' => $project->id]);

    logTime()->assertCreated()
        ->assertJsonPath('data.minutes', 90)
        ->assertJsonPath('data.work_date', '2026-10-18')
        ->assertJsonPath('data.project_id', $project->id)
        ->assertJsonPath('data.task.code', $this->task->code);

    expect(TimeEntry::first())
        ->employee_id->toBe($this->employee->id)
        ->is_billable->toBeTrue()
        ->and($this->task->activities()->where('event', 'time_logged')->exists())->toBeTrue();
});

test('time cannot be logged for a future date or with an invalid duration', function () {
    logTime(['work_date' => '2026-10-19'])->assertUnprocessable()->assertJsonValidationErrors('work_date');
    logTime(['minutes' => 0])->assertUnprocessable()->assertJsonValidationErrors('minutes');
    logTime(['minutes' => 1441])->assertUnprocessable()->assertJsonValidationErrors('minutes');
});

test('one day cannot hold more than 24 hours', function () {
    TimeEntry::factory()->create([
        'employee_id' => $this->employee->id,
        'task_id' => $this->task->id,
        'work_date' => '2026-10-18',
        'minutes' => 1400,
    ]);

    logTime(['minutes' => 60])->assertUnprocessable()->assertJsonValidationErrors('minutes');
    logTime(['minutes' => 40])->assertCreated();
});

test('time cannot be logged on a task the person cannot see or that is archived', function () {
    $this->user->role->permissions()->sync(Permission::where('slug', 'like', 'task.%')->orWhere('slug', 'like', 'time-entry.%')->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $hidden = Task::factory()->create(['company_id' => $this->company->id]);
    $hidden->forceFill(['created_by' => null])->saveQuietly();
    logTime(['task_id' => $hidden->id])->assertUnprocessable()->assertJsonValidationErrors('task_id');

    $this->task->update(['archived_at' => now()]);
    logTime()->assertUnprocessable()->assertJsonValidationErrors('task_id');
});

test('a user without an employee cannot log time', function () {
    $user = createUser();
    $user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
    Passport::actingAs($user);

    logTime()->assertForbidden();
});

test('people only list and change their own entries', function () {
    $mine = TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $this->task->id]);
    $theirs = TimeEntry::factory()->create(['task_id' => $this->task->id]);

    $this->getJson(route('time-entry.index'))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id);

    $this->putJson(route('time-entry.update', $theirs), ['minutes' => 30])->assertNotFound();
    $this->deleteJson(route('time-entry.destroy', $theirs))->assertNotFound();
});

test('the list filters by date range', function () {
    TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $this->task->id, 'work_date' => '2026-10-10']);
    $inside = TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $this->task->id, 'work_date' => '2026-10-17']);

    $this->getJson(route('time-entry.index', ['from' => '2026-10-15', 'to' => '2026-10-18']))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inside->id);
});

test('an entry can be corrected and the change is recorded on the task', function () {
    $entry = TimeEntry::factory()->create([
        'employee_id' => $this->employee->id,
        'task_id' => $this->task->id,
        'work_date' => '2026-10-17',
        'minutes' => 60,
    ]);

    $this->patchJson(route('time-entry.update', $entry), ['minutes' => 120])->assertOk()
        ->assertJsonPath('data.minutes', 120)
        ->assertJsonPath('data.work_date', '2026-10-17');

    $activity = $this->task->activities()->where('event', 'time_updated')->first();
    expect($activity->changes)->toBe(['minutes' => ['from' => 60, 'to' => 120]]);
});

test('the daily limit on update ignores the entry being changed', function () {
    $entry = TimeEntry::factory()->create([
        'employee_id' => $this->employee->id,
        'task_id' => $this->task->id,
        'work_date' => '2026-10-18',
        'minutes' => 1400,
    ]);

    $this->patchJson(route('time-entry.update', $entry), ['minutes' => 1440])->assertOk();
});

test('deleting an entry records it on the task', function () {
    $entry = TimeEntry::factory()->create(['employee_id' => $this->employee->id, 'task_id' => $this->task->id]);

    $this->deleteJson(route('time-entry.destroy', $entry))->assertOk();

    expect(TimeEntry::count())->toBe(0)
        ->and($this->task->activities()->where('event', 'time_removed')->exists())->toBeTrue();
});

test('logging time needs the time-entry permission', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    logTime()->assertForbidden();
    $this->getJson(route('time-entry.index'))->assertForbidden();
});
