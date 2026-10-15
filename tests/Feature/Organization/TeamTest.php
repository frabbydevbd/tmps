<?php

use App\Models\Authorization\Permission;
use App\Models\Organization\Team;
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
    $this->model = Team::factory()->create();
});

/**
 * Index - List all Team
 */
test('can list all team', function () {
    $response = $this->getJson(route('team.index'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Team
 */
test('can create a new team', function () {
    $payload = Team::factory()->make()->toArray();

    $response = $this->postJson(route('team.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn($id) => $id !== null)
        );

    $this->assertDatabaseHas('teams', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Team
 */
test('can show a single team', function () {
    $response = $this->getJson(route('team.show', $this->model->id));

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
 * Update - Modify a Team
 */
test('can update a team', function () {
    $payload = Team::factory()->make([
        'company_id' => $this->model->company_id,
    ])->toArray();

    $response = $this->putJson(route('team.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('teams', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Team
 */
test('can delete a team', function () {
    $response = $this->deleteJson(route('team.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('teams', ['id' => $this->model->id]);
});

/**
 * Active - List active Team
 */
test('can get all active team', function () {
    $response = $this->getJson(route('team.active'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
        );
});
