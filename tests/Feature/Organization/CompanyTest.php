<?php

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
    $this->model = Company::factory()->create();
});

/**
 * Index - List all Company
 */
test('can list all company', function () {
    $response = $this->getJson(route('company.index'));

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Company
 */
test('can create a new company', function () {
    $payload = Company::factory()->make()->toArray();

    $response = $this->postJson(route('company.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn (AssertableJson $json) => $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn ($id) => $id !== null)
        );

    $this->assertDatabaseHas('companies', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Company
 */
test('can show a single company', function () {
    $response = $this->getJson(route('company.show', $this->model->id));

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', $this->model->id)
        );
});

/**
 * Update - Modify a Company
 */
test('can update a company', function () {
    $payload = Company::factory()->make()->toArray();

    $response = $this->putJson(route('company.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('companies', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Company
 */
test('can delete a company', function () {
    $response = $this->deleteJson(route('company.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('companies', ['id' => $this->model->id]);
});

/**
 * Active - List active Company
 */
test('can get all active company', function () {
    $response = $this->getJson(route('company.active'));

    $response->assertOk()
        ->assertJson(
            fn (AssertableJson $json) => $json->has('data')
        );
});

/**
 * Scoped users see the companies they create
 */
test('a scoped user can see a company right after creating it', function () {
    $role = Role::factory()->create();
    $role->permissions()->sync(Permission::whereIn('slug', ['company.access', 'company.create'])->pluck('id'));
    $scopedUser = createUser(['role_id' => $role->id]);
    Passport::actingAs($scopedUser);

    $this->getJson(route('company.index'))->assertOk()->assertJsonCount(0, 'data');

    $companyId = $this->postJson(route('company.store'), Company::factory()->make()->toArray())
        ->assertCreated()
        ->json('data.id');

    $this->getJson(route('company.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $companyId);
});

test('cannot delete a company that still has branches', function () {
    Branch::factory()->create(['company_id' => $this->model->id]);

    $this->deleteJson(route('company.destroy', $this->model->id))
        ->assertConflict()
        ->assertJsonPath('status', false);

    $this->assertDatabaseHas('companies', ['id' => $this->model->id]);
});

test('creating a company whose slug already exists returns a conflict', function () {
    Company::factory()->create(['name' => 'Acme Ltd']);
    $payload = Company::factory()->make(['name' => 'Acme-Ltd'])->toArray();

    $this->postJson(route('company.store'), $payload)->assertConflict();
});
