<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    [$this->a, $this->b, $this->c] = Task::factory()->count(3)->create(['company_id' => $this->company->id])->all();
});

function blockTask(Task $task, Task $blocker)
{
    return test()->postJson(route('task.dependency.store', $task->id), ['depends_on_id' => $blocker->id]);
}

test('a task can be blocked by another and shows why', function () {
    blockTask($this->a, $this->b)
        ->assertCreated()
        ->assertJsonPath('data.is_blocked', true)
        ->assertJsonPath('data.blocked_by.0.id', $this->b->id)
        ->assertJsonPath('data.blocked_by.0.is_open', true);

    $this->getJson(route('task.show', $this->b->id))->assertJsonPath('data.blocking.0.id', $this->a->id);
    expect($this->a->activities()->where('event', 'dependency_added')->exists())->toBeTrue();
});

test('self, duplicate and circular dependencies are rejected', function () {
    blockTask($this->a, $this->a)->assertUnprocessable();

    blockTask($this->a, $this->b)->assertCreated();
    blockTask($this->a, $this->b)->assertUnprocessable();

    blockTask($this->b, $this->c)->assertCreated();
    blockTask($this->c, $this->a)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This dependency would create a circular chain of blocked tasks.');

    expect(DB::table('task_dependencies')->count())->toBe(2);
});

test('dependencies must stay within one company and avoid archived blockers', function () {
    $foreign = Task::factory()->create(['company_id' => Company::factory()->create()->id]);
    $archived = Task::factory()->archived()->create(['company_id' => $this->company->id]);

    blockTask($this->a, $foreign)->assertUnprocessable();
    blockTask($this->a, $archived)->assertUnprocessable();
});

test('a blocked task cannot be completed until its blockers close', function () {
    blockTask($this->a, $this->b)->assertCreated();

    $this->postJson(route('task.transition', $this->a->id), ['task_status_id' => $this->statuses['done']])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This task is blocked by unfinished tasks.');

    $this->postJson(route('task.transition', $this->b->id), ['task_status_id' => $this->statuses['done']])->assertOk();
    $this->getJson(route('task.show', $this->a->id))->assertJsonPath('data.is_blocked', false);
    $this->postJson(route('task.transition', $this->a->id), ['task_status_id' => $this->statuses['done']])->assertOk();
});

test('cancelled and archived blockers no longer block', function () {
    blockTask($this->a, $this->b)->assertCreated();
    blockTask($this->a, $this->c)->assertCreated();
    $this->b->update(['task_status_id' => $this->statuses['cancelled']]);
    $this->c->update(['archived_at' => now()]);

    $this->getJson(route('task.show', $this->a->id))
        ->assertJsonPath('data.is_blocked', false)
        ->assertJsonPath('data.open_blockers_count', 0);
});

test('can filter blocked tasks and the list shows the blocked flag', function () {
    blockTask($this->a, $this->b)->assertCreated();

    $this->getJson(route('task.index', ['blocked' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->a->id)
        ->assertJsonPath('data.0.is_blocked', true);
});

test('can remove a dependency', function () {
    blockTask($this->a, $this->b)->assertCreated();

    $this->deleteJson(route('task.dependency.destroy', [$this->a->id, $this->b->id]))
        ->assertOk()
        ->assertJsonPath('data.is_blocked', false);
    $this->deleteJson(route('task.dependency.destroy', [$this->a->id, $this->b->id]))->assertNotFound();

    expect($this->a->activities()->where('event', 'dependency_removed')->exists())->toBeTrue();
});

test('blockers the user cannot see are counted but not described', function () {
    $hidden = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $this->a->blockedBy()->attach($hidden->id);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->getJson(route('task.show', $this->a->id))
        ->assertOk()
        ->assertJsonPath('data.is_blocked', true)
        ->assertJsonCount(0, 'data.blocked_by')
        ->assertJsonPath('data.hidden_blockers_count', 1);
});

test('only task managers can change dependencies and only with visible blockers', function () {
    $hidden = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $mine = Task::factory()->create(['company_id' => $this->company->id]);
    $followed = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $followed->followers()->attach($this->employee->id);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    blockTask($mine, $hidden)->assertUnprocessable();
    blockTask($followed, $mine)->assertForbidden();
    blockTask($mine, $followed)->assertCreated();
});
