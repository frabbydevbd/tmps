<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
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
    config(['workload.busy_percent' => 80]);
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->colleague = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->guest = Employee::factory()->create(['company_id' => $this->company->id]);
});

/**
 * Availability for a Thursday 10:00-11:00 slot (a default working day).
 *
 * @param  array<int, int>  $employeeIds
 */
function availabilityFor(array $employeeIds, array $overrides = [])
{
    return test()->postJson(route('meeting.availability'), [
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'UTC',
        'employee_ids' => $employeeIds,
        ...$overrides,
    ]);
}

/**
 * An open task for the employee on 22 Oct with the given estimate.
 */
function busyTask(Employee $employee, int $minutes, array $attributes = []): Task
{
    return Task::factory()->create([
        'company_id' => test()->company->id,
        'assignee_id' => $employee->id,
        'estimate_minutes' => $minutes,
        'start_date' => '2026-10-22',
        'due_date' => '2026-10-22',
        ...$attributes,
    ]);
}

test('people with no work that day are available', function () {
    availabilityFor([$this->colleague->id])
        ->assertOk()
        ->assertJsonPath('data.0.employee_id', $this->colleague->id)
        ->assertJsonPath('data.0.status', 'available')
        ->assertJsonPath('data.0.tasks.count', 0)
        ->assertJsonPath('data.0.tasks.capacity_minutes', 480)
        ->assertJsonPath('data.0.meetings', []);
});

test('task estimates that day decide between available, busy and over', function () {
    $light = Employee::factory()->create(['company_id' => $this->company->id]);
    busyTask($this->colleague, 600);
    busyTask($this->guest, 420);
    busyTask($light, 120);

    $rows = collect(availabilityFor([$this->colleague->id, $this->guest->id, $light->id])->assertOk()->json('data'))->keyBy('employee_id');

    expect($rows[$this->colleague->id]['status'])->toBe('over')
        ->and($rows[$this->colleague->id]['tasks']['assigned_minutes'])->toBe(600)
        ->and($rows[$this->colleague->id]['tasks']['load_percent'])->toBe(125)
        ->and($rows[$this->guest->id]['status'])->toBe('busy')
        ->and($rows[$light->id]['status'])->toBe('available')
        ->and($rows[$light->id]['tasks']['count'])->toBe(1)
        ->and($rows[$light->id]['tasks']['due_count'])->toBe(1);
});

test('a task spread over several days only counts its share for the meeting day', function () {
    // Mon 19 to Thu 22 Oct: four working days, so 1,600 minutes is 400 a day.
    busyTask($this->colleague, 1600, ['start_date' => '2026-10-19', 'due_date' => '2026-10-22']);

    availabilityFor([$this->colleague->id])
        ->assertOk()
        ->assertJsonPath('data.0.tasks.assigned_minutes', 400)
        ->assertJsonPath('data.0.status', 'busy');
});

test('finished and archived tasks do not make anyone busy', function () {
    busyTask($this->colleague, 600, ['task_status_id' => TaskStatus::where('category', 'done')->value('id')]);
    busyTask($this->colleague, 600, ['archived_at' => now()]);

    availabilityFor([$this->colleague->id])->assertOk()->assertJsonPath('data.0.status', 'available');
});

test('an overlapping meeting wins over task load, and private meetings show as busy', function () {
    // A user without all.meeting.access cannot see someone else's private meeting.
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['meeting.access', 'task.access', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $other = Meeting::factory()->createdBy(createUser(['employee_id' => $this->guest->id]))->at('2026-10-22 10:30:00')
        ->visibility(Meeting::VISIBILITY_CONFIDENTIAL)
        ->create(['company_id' => $this->company->id, 'organizer_id' => $this->guest->id, 'title' => 'Salary review']);
    $other->participants()->create(['employee_id' => $this->colleague->id, 'is_required' => true]);
    busyTask($this->colleague, 60);

    availabilityFor([$this->colleague->id])
        ->assertOk()
        ->assertJsonPath('data.0.status', 'in_meeting')
        ->assertJsonPath('data.0.meetings.0.title', 'Busy')
        ->assertJsonPath('data.0.tasks.count', 1);

    // While editing a meeting, it is not a clash with itself.
    $invitee = Employee::factory()->create(['company_id' => $this->company->id]);
    $own = Meeting::factory()->at('2026-10-22 10:00:00')->withParticipants([$invitee->id])->create(['company_id' => $this->company->id, 'organizer_id' => $this->employee->id]);
    availabilityFor([$invitee->id])->assertJsonPath('data.0.status', 'in_meeting');
    availabilityFor([$invitee->id], ['meeting_id' => $own->id])->assertJsonPath('data.0.status', 'available');
});

test('a day outside the person\'s schedule is off', function () {
    // Friday is not a default working day.
    availabilityFor([$this->colleague->id], ['starts_at' => '2026-10-23 10:00', 'ends_at' => '2026-10-23 11:00'])
        ->assertOk()
        ->assertJsonPath('data.0.status', 'off');
});

test('people outside the user\'s company scope are left out', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['meeting.access', 'task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    DB::table('user_company_scopes')->insertOrIgnore(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    getMyCompanyIds($this->user->id, true);
    $outsider = Employee::factory()->create(['company_id' => Company::factory()->create()->id]);

    $ids = collect(availabilityFor([$this->colleague->id, $outsider->id])->assertOk()->json('data'))->pluck('employee_id')->all();

    expect($ids)->toBe([$this->colleague->id]);
});

test('availability needs a valid slot, people and meeting access', function () {
    availabilityFor([])->assertUnprocessable()->assertJsonValidationErrors('employee_ids');
    availabilityFor([$this->colleague->id], ['ends_at' => '2026-10-22 09:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');

    $this->user->role->permissions()->sync([]);
    cache()->forget("role:{$this->user->role_id}:permissions");
    availabilityFor([$this->colleague->id])->assertForbidden();
});
