<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->tasks = Task::factory()->count(3)->create(['company_id' => $this->company->id, 'start_date' => '2026-11-01', 'due_date' => '2026-11-10']);
});

function bulk(array $taskIds, array $payload)
{
    return test()->postJson(route('task.bulk'), ['task_ids' => $taskIds, ...$payload]);
}

test('changes priority of every selected task', function () {
    bulk($this->tasks->pluck('id')->all(), ['action' => 'priority', 'priority' => Task::PRIORITY_URGENT])
        ->assertOk()
        ->assertJsonPath('message', '3 task(s) updated.')
        ->assertJsonCount(3, 'data.succeeded');

    expect(Task::pluck('priority')->unique()->all())->toBe([Task::PRIORITY_URGENT])
        ->and($this->tasks[0]->activities()->where('event', 'updated')->exists())->toBeTrue();
});

test('reports failures per task instead of failing silently', function () {
    [$open, $withChild, $archived] = $this->tasks;
    Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $withChild->id]);
    $archived->update(['archived_at' => now()]);

    $response = bulk([$open->id, $withChild->id, $archived->id, 999999], [
        'action' => 'status',
        'task_status_id' => $this->statuses['done'],
    ])->assertOk()->assertJsonPath('message', '1 task(s) updated, 3 could not be changed.');

    expect($response->json('data.succeeded'))->toBe([$open->id])
        ->and(collect($response->json('data.failed'))->pluck('message', 'id')->all())->toBe([
            $withChild->id => 'Complete or cancel all subtasks first.',
            $archived->id => 'Restore this task before changing it.',
            999999 => 'Task not found.',
        ]);
});

test('can reassign and clear due dates in bulk', function () {
    $employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $ids = $this->tasks->pluck('id')->all();

    bulk($ids, ['action' => 'assignee', 'assignee_id' => $employee->id])->assertOk();
    bulk($ids, ['action' => 'due_date', 'due_date' => null])->assertOk();

    expect(Task::pluck('assignee_id')->unique()->all())->toBe([$employee->id])
        ->and(Task::whereNotNull('due_date')->count())->toBe(0);
});

test('a due date before the start date fails for that task only', function () {
    $this->tasks[0]->update(['start_date' => '2026-12-01']);

    $response = bulk($this->tasks->pluck('id')->all(), ['action' => 'due_date', 'due_date' => '2026-11-20'])->assertOk();

    expect($response->json('data.failed.0.id'))->toBe($this->tasks[0]->id)
        ->and($response->json('data.succeeded'))->toHaveCount(2);
});

test('can add and remove tags in bulk', function () {
    $ids = $this->tasks->pluck('id')->all();

    bulk($ids, ['action' => 'add_tags', 'tags' => ['Q4', 'finance']])->assertOk();
    bulk([$ids[0]], ['action' => 'remove_tags', 'tags' => ['FINANCE']])->assertOk();

    expect($this->tasks[0]->tags()->pluck('name')->all())->toBe(['q4'])
        ->and($this->tasks[1]->tags()->pluck('name')->all())->toBe(['finance', 'q4']);
});

test('can archive and restore in bulk with the archive permission only', function () {
    $ids = $this->tasks->pluck('id')->all();

    bulk($ids, ['action' => 'archive', 'reason' => 'Sprint cancelled'])->assertOk();
    expect(Task::whereNull('archived_at')->count())->toBe(0);

    bulk($ids, ['action' => 'restore'])->assertOk();
    expect(Task::whereNotNull('archived_at')->count())->toBe(0);

    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.task.access', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    bulk($ids, ['action' => 'archive'])->assertForbidden();
});

test('tasks outside the user visibility are reported as not found', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $hidden = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);

    bulk([$hidden->id], ['action' => 'priority', 'priority' => Task::PRIORITY_LOW])
        ->assertOk()
        ->assertJsonPath('data.failed.0.message', 'Task not found.');

    expect($hidden->fresh()->priority)->not->toBe(Task::PRIORITY_LOW);
});

test('bulk requests are validated', function () {
    bulk([], ['action' => 'priority'])->assertUnprocessable()->assertJsonValidationErrors(['task_ids', 'priority']);
    bulk([$this->tasks[0]->id], ['action' => 'explode'])->assertUnprocessable()->assertJsonValidationErrors('action');
    bulk([$this->tasks[0]->id], ['action' => 'due_date'])->assertUnprocessable()->assertJsonValidationErrors('due_date');
});
