<?php

use App\Models\Authorization\Permission;
use App\Models\Organization\Branch;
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
    $this->model = Branch::factory()->create();
});

/**
 * Index - List all Branch
 */
test('can list all branch', function () {
    $response = $this->getJson(route('branch.index'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Branch
 */
test('can create a new branch', function () {
    $payload = Branch::factory()->make()->toArray();

    $response = $this->postJson(route('branch.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn($id) => $id !== null)
        );

    $this->assertDatabaseHas('branches', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Branch
 */
test('can show a single branch', function () {
    $response = $this->getJson(route('branch.show', $this->model->id));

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
 * Update - Modify a Branch
 */
test('can update a branch', function () {
    $payload = Branch::factory()->make()->toArray();

    $response = $this->putJson(route('branch.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('branches', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Branch
 */
test('can delete a branch', function () {
    $response = $this->deleteJson(route('branch.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('branches', ['id' => $this->model->id]);
});

/**
 * Active - List active Branch
 */
test('can get all active branch', function () {
    $response = $this->getJson(route('branch.active'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
        );
});
