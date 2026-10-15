<?php

use App\Models\Authorization\Permission;
use App\Models\Organization\Designation;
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
    $this->model = Designation::factory()->create();
});

/**
 * Index - List all Designation
 */
test('can list all designation', function () {
    $response = $this->getJson(route('designation.index'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Designation
 */
test('can create a new designation', function () {
    $payload = Designation::factory()->make()->toArray();

    $response = $this->postJson(route('designation.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn($id) => $id !== null)
        );

    $this->assertDatabaseHas('designations', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Designation
 */
test('can show a single designation', function () {
    $response = $this->getJson(route('designation.show', $this->model->id));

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
 * Update - Modify a Designation
 */
test('can update a designation', function () {
    $payload = Designation::factory()->make([
        'company_id' => $this->model->company_id,
    ])->toArray();

    $response = $this->putJson(route('designation.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('designations', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Designation
 */
test('can delete a designation', function () {
    $response = $this->deleteJson(route('designation.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('designations', ['id' => $this->model->id]);
});

/**
 * Active - List active Designation
 */
test('can get all active designation', function () {
    $response = $this->getJson(route('designation.active'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
        );
});
