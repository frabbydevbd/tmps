<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Workload\EmployeeCapacity;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->person = Employee::factory()->create(['company_id' => $this->company->id]);
});

function capacityPayload(array $overrides = []): array
{
    return [
        'effective_from' => '2026-11-01',
        'daily_minutes' => 360,
        'working_days' => [1, 2, 3, 4, 6, 7],
        'note' => 'Part time from November',
        ...$overrides,
    ];
}

test('can record a capacity and list the history', function () {
    $this->travelTo('2026-10-18');
    EmployeeCapacity::factory()->create(['employee_id' => $this->person->id, 'effective_from' => '2026-01-01', 'daily_minutes' => 480]);

    $this->postJson(route('employee-capacity.store', $this->person->id), capacityPayload())
        ->assertCreated()
        ->assertJsonPath('data.daily_minutes', 360)
        ->assertJsonPath('data.working_days', [6, 7, 1, 2, 3, 4])
        ->assertJsonPath('data.weekly_minutes', 2160)
        ->assertJsonPath('data.created_by.id', $this->user->id);

    $this->getJson(route('employee-capacity.index', $this->person->id))
        ->assertOk()
        ->assertJsonCount(2, 'data.records')
        ->assertJsonPath('data.records.0.effective_from', '2026-11-01')
        ->assertJsonPath('data.current.daily_minutes', 480)
        ->assertJsonPath('data.current.is_default', false)
        ->assertJsonPath('data.default.weekly_minutes', 6 * 480);
});

test('a person cannot have two capacities starting on the same date', function () {
    EmployeeCapacity::factory()->create(['employee_id' => $this->person->id, 'effective_from' => '2026-11-01']);

    $this->postJson(route('employee-capacity.store', $this->person->id), capacityPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('effective_from');

    $this->postJson(route('employee-capacity.store', $this->employee->id), capacityPayload())->assertCreated();
});

test('capacity input is validated', function () {
    $this->postJson(route('employee-capacity.store', $this->person->id), capacityPayload([
        'daily_minutes' => 2000,
        'working_days' => [0, 3, 3],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['daily_minutes', 'working_days.0', 'working_days.1']);
});

test('can update and delete a capacity record', function () {
    $capacity = EmployeeCapacity::factory()->create(['employee_id' => $this->person->id, 'effective_from' => '2026-11-01']);

    $this->putJson(route('employee-capacity.update', $capacity->id), capacityPayload(['daily_minutes' => 300]))
        ->assertOk()
        ->assertJsonPath('data.daily_minutes', 300);

    $this->deleteJson(route('employee-capacity.destroy', $capacity->id))->assertOk();
    expect(EmployeeCapacity::count())->toBe(0);
});

test('managing capacity requires the workload edit permission', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['workload.access', 'all.task.access', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->getJson(route('employee-capacity.index', $this->person->id))->assertOk();
    $this->postJson(route('employee-capacity.store', $this->person->id), capacityPayload())->assertForbidden();
});

test('capacity of people outside the user scope cannot be managed', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['workload.access', 'workload.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $capacity = EmployeeCapacity::factory()->create(['employee_id' => $this->person->id]);

    $this->getJson(route('employee-capacity.index', $this->person->id))->assertForbidden();
    $this->postJson(route('employee-capacity.store', $this->person->id), capacityPayload())->assertForbidden();
    $this->deleteJson(route('employee-capacity.destroy', $capacity->id))->assertForbidden();

    $this->postJson(route('employee-capacity.store', $this->employee->id), capacityPayload())->assertCreated();
});
