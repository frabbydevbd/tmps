<?php

use App\Models\Authorization\Permission;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
    $this->defaultStatus = TaskStatus::where('is_default', true)->first();
});

function taskStatusPayload(array $overrides = []): array
{
    return [
        'name' => 'Blocked',
        'category' => TaskStatus::CATEGORY_IN_PROGRESS,
        'color' => '#123456',
        'is_default' => false,
        'is_active' => true,
        ...$overrides,
    ];
}

test('can list task statuses in display order', function () {
    $this->getJson(route('task-status.index'))
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json->has('data', 5)->has('links')->has('meta')->etc())
        ->assertJsonPath('data.0.name', 'To Do');
});

test('can create a task status with allowed next statuses', function () {
    $done = TaskStatus::where('category', TaskStatus::CATEGORY_DONE)->first();

    $response = $this->postJson(route('task-status.store'), taskStatusPayload(['next_status_ids' => [$done->id]]));

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Blocked')
        ->assertJsonPath('data.next_statuses.0.id', $done->id);
});

test('making a status the default clears the previous default', function () {
    $this->postJson(route('task-status.store'), taskStatusPayload(['is_default' => true]))->assertCreated();

    expect($this->defaultStatus->fresh()->is_default)->toBeFalse()
        ->and(TaskStatus::where('is_default', true)->count())->toBe(1);
});

test('a done or cancelled status cannot be the default', function () {
    $this->postJson(route('task-status.store'), taskStatusPayload([
        'category' => TaskStatus::CATEGORY_DONE,
        'is_default' => true,
    ]))->assertUnprocessable();
});

test('the default status cannot be unset or deactivated directly', function () {
    $payload = taskStatusPayload(['name' => $this->defaultStatus->name, 'category' => TaskStatus::CATEGORY_TODO]);

    $this->putJson(route('task-status.update', $this->defaultStatus->id), [...$payload, 'is_default' => false])
        ->assertUnprocessable();
    $this->putJson(route('task-status.update', $this->defaultStatus->id), [...$payload, 'is_default' => true, 'is_active' => false])
        ->assertUnprocessable();
});

test('cannot delete the default status', function () {
    $this->deleteJson(route('task-status.destroy', $this->defaultStatus->id))->assertUnprocessable();
});

test('cannot delete a status used by tasks', function () {
    $status = TaskStatus::factory()->create();
    Task::factory()->create(['task_status_id' => $status->id]);

    $this->deleteJson(route('task-status.destroy', $status->id))->assertUnprocessable();
    $this->assertDatabaseHas('task_statuses', ['id' => $status->id]);
});

test('can delete an unused status', function () {
    $status = TaskStatus::factory()->create();

    $this->deleteJson(route('task-status.destroy', $status->id))->assertOk();
    $this->assertDatabaseMissing('task_statuses', ['id' => $status->id]);
});

test('active statuses are available to task users', function () {
    TaskStatus::factory()->inactive()->create(['name' => 'Old']);

    $this->getJson(route('task-status.active'))
        ->assertOk()
        ->assertJsonCount(5, 'data');
});

test('task status management requires permission', function () {
    $this->user->role->permissions()->sync(Permission::where('slug', 'task.access')->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->getJson(route('task-status.index'))->assertForbidden();
    $this->postJson(route('task-status.store'), taskStatusPayload())->assertForbidden();
    $this->getJson(route('task-status.active'))->assertOk();
});
