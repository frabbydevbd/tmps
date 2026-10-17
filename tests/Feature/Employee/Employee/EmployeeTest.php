<?php

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\User;
use App\Notifications\Employee\EmployeeWelcomeNotification;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
    $this->model = Employee::factory()->create();
});

/**
 * Index - List all Employee
 */
test('can list all employee', function () {
    $response = $this->getJson(route('employee.index'));

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Employee
 */
test('can create a new employee', function () {
    $payload = Employee::factory()->make()->toArray();

    $response = $this->postJson(route('employee.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn (AssertableJson $json) => $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn ($id) => $id !== null)
        );

    $this->assertDatabaseHas('employees', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Employee
 */
test('can show a single employee', function () {
    $response = $this->getJson(route('employee.show', $this->model->id));

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', $this->model->id)
        );
});

/**
 * Store - Create new Employee with system access (is_auth)
 */
test('creating an employee with is_auth grants system access and sends a welcome email', function () {
    Notification::fake();

    $role = Role::factory()->create();
    $company = Company::factory()->create();
    $branch = Branch::factory()->create(['company_id' => $company->id]);

    $payload = Employee::factory()->make(['is_auth' => true])->toArray();
    $payload['role_id'] = $role->id;
    $payload['company_id'] = [$company->id];
    $payload['branch_id'] = [$branch->id];

    $response = $this->postJson(route('employee.store'), $payload);

    $response->assertCreated();

    $employeeId = $response['data']['id'];

    $user = User::where('employee_id', $employeeId)->first();
    expect($user)->not->toBeNull();
    expect($user->username)->toBe($payload['code']);

    $this->assertDatabaseHas('user_company_scopes', [
        'user_id' => $user->id,
        'company_id' => $company->id,
    ]);
    $this->assertDatabaseHas('user_branch_scopes', [
        'user_id' => $user->id,
        'branch_id' => $branch->id,
    ]);

    Notification::assertSentTo($user, EmployeeWelcomeNotification::class);
});

/**
 * Search - Filter employees by name
 */
test('can search employees by name', function () {
    $employee = Employee::factory()->create(['first_name' => 'Zebulon', 'last_name' => 'Quartz']);

    $this->getJson(route('employee.index', ['search_data' => 'Zebulon Quartz']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $employee->id);
});

/**
 * Index - Edit tokens are only issued from show
 */
test('employee list does not expose edit tokens', function () {
    $this->getJson(route('employee.index'))
        ->assertOk()
        ->assertJsonMissingPath('data.0.token');
});

/**
 * Update - Requires the edit token issued by show
 */
test('can update an employee with the token from show', function () {
    $token = $this->getJson(route('employee.show', $this->model->id))->json('data.token');

    $response = $this->putJson(route('employee.update', $this->model->id), [
        'code' => $this->model->code,
        'first_name' => 'Updated',
        'last_name' => 'Name',
        'gender_id' => $this->model->gender_id,
        'status' => 1,
        'token' => $token,
    ]);

    $response->assertOk();
    expect($this->model->fresh()->name)->toBe('Updated Name');
});

test('cannot update an employee without a token', function () {
    $this->putJson(route('employee.update', $this->model->id), [
        'code' => $this->model->code,
        'first_name' => 'Updated',
        'last_name' => 'Name',
        'gender_id' => $this->model->gender_id,
        'status' => 1,
    ])->assertForbidden();
});

test('cannot update an employee with an invalid token', function () {
    $this->putJson(route('employee.update', $this->model->id), [
        'token' => 'not-a-valid-token',
    ])->assertForbidden();
});

test('cannot update an employee with a token issued for another employee', function () {
    $otherEmployee = Employee::factory()->create();
    $token = $this->getJson(route('employee.show', $otherEmployee->id))->json('data.token');

    $this->putJson(route('employee.update', $this->model->id), [
        'code' => $this->model->code,
        'first_name' => 'Updated',
        'last_name' => 'Name',
        'gender_id' => $this->model->gender_id,
        'status' => 1,
        'token' => $token,
    ])->assertForbidden();
});

/**
 * Data scope - users without all.company.access only see their companies' employees
 */
function scopeUserToCompany(User $user, Company $company): void
{
    $user->role->permissions()->sync(
        Permission::whereNotIn('slug', ['all.company.access', 'all.branch.access'])->pluck('id')
    );
    cache()->forget("role:{$user->role_id}:permissions");

    DB::table('user_company_scopes')->insert([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    cache()->forget("user:{$user->id}:companies");
    cache()->forget("user:{$user->id}:company_ids");
}

test('employee list is limited to the user company scope', function () {
    $myCompany = Company::factory()->create();
    $otherCompany = Company::factory()->create();
    $myEmployee = Employee::factory()->create(['company_id' => $myCompany->id]);
    $otherEmployee = Employee::factory()->create(['company_id' => $otherCompany->id]);
    scopeUserToCompany($this->user, $myCompany);

    $ids = collect($this->getJson(route('employee.index'))->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($myEmployee->id)
        ->not->toContain($otherEmployee->id);
});

test('cannot show an employee outside the user company scope', function () {
    $myCompany = Company::factory()->create();
    $otherEmployee = Employee::factory()->create(['company_id' => Company::factory()->create()->id]);
    scopeUserToCompany($this->user, $myCompany);

    $this->getJson(route('employee.show', $otherEmployee->id))->assertNotFound();
});

test('cannot update an employee outside the user company scope', function () {
    $myCompany = Company::factory()->create();
    $otherEmployee = Employee::factory()->create(['company_id' => Company::factory()->create()->id]);
    $token = encrypt(['uid' => $this->user->id, 'id' => $otherEmployee->id, 'ti' => now()->timestamp]);
    scopeUserToCompany($this->user, $myCompany);

    $this->putJson(route('employee.update', $otherEmployee->id), [
        'code' => $otherEmployee->code,
        'first_name' => 'Updated',
        'last_name' => 'Name',
        'gender_id' => $otherEmployee->gender_id,
        'status' => 1,
        'token' => $token,
    ])->assertNotFound();

    expect($otherEmployee->fresh()->first_name)->not->toBe('Updated');
});
