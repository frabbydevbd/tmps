<?php

use App\Models\Authorization\Permission;
use App\Models\Organization\Department;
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
    $this->model = Department::factory()->create();
});

/**
 * Index - List all Department
 */
test('can list all department', function () {
    $response = $this->getJson(route('department.index'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Department
 */
test('can create a new department', function () {
    $payload = Department::factory()->make()->toArray();

    $response = $this->postJson(route('department.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn($id) => $id !== null)
        );

    $this->assertDatabaseHas('departments', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Department
 */
test('can show a single department', function () {
    $response = $this->getJson(route('department.show', $this->model->id));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', $this->model->id)
        );
});

/**
 * Update - Modify a Department
 */
test('can update a department', function () {
    $payload = Department::factory()->make([
        'company_id' => $this->model->company_id,
    ])->toArray();

    $response = $this->putJson(route('department.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('departments', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Department
 */
test('can delete a department', function () {
    $response = $this->deleteJson(route('department.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('departments', ['id' => $this->model->id]);
});

/**
 * Active - List active Department
 */
test('can get all active department', function () {
    $response = $this->getJson(route('department.active'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
        );
});
