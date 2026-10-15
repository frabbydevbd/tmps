<?php

use App\Models\Authorization\Permission;
use App\Models\Configaration\Gender;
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
    $this->model = Gender::factory()->create();
});

/**
 * Index - List all Gender
 */
test('can list all gender', function () {
    $response = $this->getJson(route('gender.index'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('links')
                ->has('meta')
        );
});

/**
 * Store - Create new Gender
 */
test('can create a new gender', function () {
    $payload = Gender::factory()->make()->toArray();

    $response = $this->postJson(route('gender.store'), $payload);

    $response->assertCreated()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json
                ->has('status')
                ->has('message')
                ->has('data')->where('data.id', fn($id) => $id !== null)
        );

    $this->assertDatabaseHas('genders', [
        'id' => $response['data']['id'] ?? null,
    ]);
});

/**
 * Show - Retrieve a single Gender
 */
test('can show a single gender', function () {
    $response = $this->getJson(route('gender.show', $this->model->id));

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
 * Update - Modify a Gender
 */
test('can update a gender', function () {
    $payload = Gender::factory()->make()->toArray();

    $response = $this->putJson(route('gender.update', $this->model->id), $payload);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
                ->has('status')
                ->has('message')
                ->where('data.id', $this->model->id)
        );

    $this->assertDatabaseHas('genders', ['id' => $this->model->id]);
});

/**
 * Destroy - Delete a Gender
 */
test('can delete a gender', function () {
    $response = $this->deleteJson(route('gender.destroy', $this->model->id));

    $response->assertOk();
    $this->assertDatabaseMissing('genders', ['id' => $this->model->id]);
});

/**
 * Active - List active Gender
 */
test('can get all active gender', function () {
    $response = $this->getJson(route('gender.active'));

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('data')
        );
});

/**
 * Rearrange - Reorder Gender
 */
test('can rearrange genders', function () {
    $second = Gender::factory()->create();
    $third = Gender::factory()->create();

    $response = $this->postJson(route('gender.rearrange'), [
        'gender_ids' => [$third->id, $this->model->id, $second->id],
    ]);

    $response->assertOk()
        ->assertJson(
            fn(AssertableJson $json) =>
            $json->has('status')
                ->has('message')
                ->has('data')
        );

    $this->assertDatabaseHas('genders', ['id' => $third->id, 'display_order' => 1]);
    $this->assertDatabaseHas('genders', ['id' => $this->model->id, 'display_order' => 2]);
    $this->assertDatabaseHas('genders', ['id' => $second->id, 'display_order' => 3]);
});
