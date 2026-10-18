<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\Fluent\AssertableJson;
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
    $this->otherUser = createUser();
    $this->task = Task::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id]);
});

function taskPayload(array $overrides = []): array
{
    return [
        'title' => 'Prepare quarterly plan',
        'description' => 'Collect inputs from every department.',
        'company_id' => test()->company->id,
        'priority' => Task::PRIORITY_HIGH,
        'start_date' => '2026-11-01',
        'due_date' => '2026-11-10',
        'estimate_minutes' => 240,
        ...$overrides,
    ];
}

/**
 * The company is fixed once a task exists, so updates never send it.
 */
function taskUpdatePayload(array $overrides = []): array
{
    return array_diff_key(taskPayload($overrides), ['company_id' => true]);
}

/**
 * Restrict the acting user to the given permissions (no all.task.access).
 *
 * @param  array<int, string>  $slugs
 */
function restrictTaskUser(User $user, array $slugs = ['task.access', 'task.create', 'task.edit', 'task.destroy', 'all.company.access', 'all.branch.access']): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function transitionTask(Task $task, int $statusId, ?string $reason = null)
{
    return test()->postJson(route('task.transition', $task->id), array_filter([
        'task_status_id' => $statusId,
        'reason' => $reason,
    ]));
}

/**
 * Index
 */
test('can list tasks with pagination', function () {
    $this->getJson(route('task.index'))
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json->has('data', 1)->has('links')->has('meta'))
        ->assertJsonPath('data.0.code', $this->task->fresh()->code);
});

test('can filter tasks by priority and search text', function () {
    Task::factory()->create(['company_id' => $this->company->id, 'title' => 'Urgent server patch', 'priority' => Task::PRIORITY_URGENT]);

    $this->getJson(route('task.index', ['priority' => Task::PRIORITY_URGENT, 'search_data' => 'server']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Urgent server patch');
});

test('can filter overdue tasks', function () {
    $overdue = Task::factory()->create(['company_id' => $this->company->id, 'start_date' => null, 'due_date' => now()->subDay()->toDateString()]);
    Task::factory()->create([
        'company_id' => $this->company->id,
        'start_date' => null,
        'due_date' => now()->subDay()->toDateString(),
        'task_status_id' => $this->statuses['done'],
    ]);

    $this->getJson(route('task.index', ['overdue' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $overdue->id)
        ->assertJsonPath('data.0.is_overdue', true);
});

test('can sort tasks by a whitelisted column only', function () {
    Task::factory()->create(['company_id' => $this->company->id, 'due_date' => now()->addYear()->toDateString()]);

    $this->getJson(route('task.index', ['sort_by' => 'due_date', 'sort_direction' => 'desc']))
        ->assertOk()
        ->assertJsonPath('data.0.due_date', now()->addYear()->toDateString());

    $this->getJson(route('task.index', ['sort_by' => 'password']))->assertOk();
});

/**
 * Store
 */
test('can create a task with a generated code, default status and history', function () {
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);
    $member = Employee::factory()->create(['company_id' => $this->company->id]);

    $response = $this->postJson(route('task.store'), taskPayload([
        'assignee_id' => $assignee->id,
        'member_ids' => [$member->id],
        'follower_ids' => [$this->employee->id],
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.status.category', TaskStatus::CATEGORY_TODO)
        ->assertJsonPath('data.priority.label', 'High')
        ->assertJsonPath('data.assignee.id', $assignee->id)
        ->assertJsonPath('data.members.0.id', $member->id)
        ->assertJsonPath('data.followers.0.id', $this->employee->id);

    $task = Task::find($response->json('data.id'));
    expect($task->code)->toBe(Task::codeFor($task->id))
        ->and($task->created_by)->toBe($this->user->id)
        ->and($task->activities()->pluck('event')->all())->toBe(['created']);
});

test('task creation validates dates, priority and member overlap', function () {
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);

    $this->postJson(route('task.store'), taskPayload([
        'due_date' => '2026-10-01',
        'priority' => 9,
        'assignee_id' => $assignee->id,
        'member_ids' => [$assignee->id],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['due_date', 'priority', 'member_ids.0']);
});

test('cannot assign an inactive employee or one outside the user scope', function (string $case) {
    if ($case === 'outside scope') {
        restrictTaskUser($this->user, ['task.access', 'task.create']);
        DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    }
    $employee = $case === 'inactive'
        ? Employee::factory()->create(['company_id' => $this->company->id, 'is_active' => false])
        : Employee::factory()->create(['company_id' => Company::factory()->create()->id]);

    $this->postJson(route('task.store'), taskPayload(['assignee_id' => $employee->id]))
        ->assertUnprocessable();
})->with(['inactive', 'outside scope']);

test('cannot create a task in a company outside the user scope', function () {
    $otherCompany = Company::factory()->create();
    restrictTaskUser($this->user, ['task.access', 'task.create']);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);

    $this->postJson(route('task.store'), taskPayload(['company_id' => $otherCompany->id]))->assertForbidden();
});

/**
 * Subtasks
 */
test('can create a subtask under an accessible parent', function () {
    $response = $this->postJson(route('task.store'), taskPayload(['parent_id' => $this->task->id]));

    $response->assertCreated()->assertJsonPath('data.parent.id', $this->task->id);

    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.subtasks_count', 1)
        ->assertJsonPath('data.subtasks.0.id', $response->json('data.id'));
});

test('a subtask must belong to the same company as its parent', function () {
    $otherCompany = Company::factory()->create();

    $this->postJson(route('task.store'), taskPayload(['company_id' => $otherCompany->id, 'parent_id' => $this->task->id]))
        ->assertUnprocessable();
});

test('a task cannot be its own parent or form a cycle', function () {
    $child = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $this->task->id]);
    $grandchild = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $child->id]);

    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload([
        'title' => $this->task->title,
        'parent_id' => $this->task->id,
        'lock_version' => 0,
    ]))->assertUnprocessable()->assertJsonPath('message', 'A task cannot be its own parent.');

    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload([
        'title' => $this->task->title,
        'parent_id' => $grandchild->id,
        'lock_version' => 0,
    ]))->assertUnprocessable()->assertJsonPath('message', 'This parent would create a circular task hierarchy.');

    expect($this->task->fresh()->parent_id)->toBeNull();
});

test('subtasks cannot be nested deeper than the maximum depth', function () {
    $parent = $this->task;
    for ($level = 2; $level <= Task::MAX_DEPTH; $level++) {
        $parent = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $parent->id]);
    }

    $this->postJson(route('task.store'), taskPayload(['parent_id' => $parent->id]))->assertUnprocessable();
});

/**
 * Show / update
 */
test('can show a task with its allowed next statuses', function () {
    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.id', $this->task->id)
        ->assertJsonCount(4, 'data.allowed_statuses');
});

test('can update a task and its changes are recorded', function () {
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);

    $response = $this->putJson(route('task.update', $this->task->id), taskUpdatePayload([
        'title' => 'Renamed task',
        'assignee_id' => $assignee->id,
        'lock_version' => 0,
    ]));

    $response->assertOk()
        ->assertJsonPath('data.title', 'Renamed task')
        ->assertJsonPath('data.lock_version', 1);

    $activity = $this->task->activities()->where('event', 'updated')->first();
    expect($activity->changes['title']['to'])->toBe('Renamed task')
        ->and($activity->changes['assignee_id'])->toBe(['from' => null, 'to' => ['id' => $assignee->id, 'name' => $assignee->name]])
        ->and($activity->user_id)->toBe($this->user->id);
});

test('a stale lock version is rejected so concurrent edits are not lost', function () {
    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload(['title' => 'First edit', 'lock_version' => 0]))->assertOk();

    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload(['title' => 'Second edit', 'lock_version' => 0]))
        ->assertConflict();

    expect($this->task->fresh()->title)->toBe('First edit');
});

test('the company of a task cannot be changed', function () {
    $otherCompany = Company::factory()->create();

    $this->putJson(route('task.update', $this->task->id), taskPayload([
        'company_id' => $otherCompany->id,
        'lock_version' => 0,
    ]))->assertUnprocessable()->assertJsonValidationErrors('company_id');
});

test('an inactive employee already on a task does not block other edits', function () {
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->task->update(['assignee_id' => $assignee->id]);
    $assignee->update(['is_active' => false]);

    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload([
        'title' => 'Still editable',
        'assignee_id' => $assignee->id,
        'lock_version' => 0,
    ]))->assertOk();
});

test('updating members and followers records who was added and removed', function () {
    [$first, $second] = Employee::factory()->count(2)->create(['company_id' => $this->company->id]);
    $this->task->members()->attach($first->id);

    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload([
        'title' => $this->task->title,
        'member_ids' => [$second->id],
        'lock_version' => 0,
    ]))->assertOk()->assertJsonPath('data.members.0.id', $second->id);

    expect($this->task->activities()->pluck('event')->all())->toContain('member_added', 'member_removed')
        ->and($this->task->activities()->where('event', 'member_added')->first()->changes['employees']['to'])
        ->toBe([['id' => $second->id, 'name' => $second->name]]);
});

/**
 * Status transitions
 */
test('completing a task sets the completion time', function () {
    transitionTask($this->task, $this->statuses['in_progress'])->assertOk();
    transitionTask($this->task, $this->statuses['done'])->assertOk()->assertJsonPath('data.status.category', 'done');

    expect($this->task->fresh()->completed_at)->not->toBeNull()
        ->and($this->task->activities()->pluck('event')->all())->toContain('status_changed', 'completed');
});

test('reopening requires a reason, clears completion and keeps history', function () {
    transitionTask($this->task, $this->statuses['done'])->assertOk();

    transitionTask($this->task, $this->statuses['in_progress'])->assertUnprocessable();
    transitionTask($this->task, $this->statuses['in_progress'], 'Client found a bug')->assertOk();

    $reopened = $this->task->activities()->where('event', 'reopened')->first();
    expect($this->task->fresh()->completed_at)->toBeNull()
        ->and($reopened->reason)->toBe('Client found a bug')
        ->and($this->task->activities()->where('event', 'completed')->exists())->toBeTrue();
});

test('cancelling requires a reason', function () {
    transitionTask($this->task, $this->statuses['cancelled'])->assertUnprocessable();
    transitionTask($this->task, $this->statuses['cancelled'], 'No longer needed')->assertOk();
});

test('a parent cannot be completed while subtasks are open', function () {
    $child = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $this->task->id]);

    transitionTask($this->task, $this->statuses['done'])->assertUnprocessable();

    transitionTask($child, $this->statuses['done'])->assertOk();
    transitionTask($this->task, $this->statuses['done'])->assertOk();
});

test('configured workflow transitions are enforced', function () {
    TaskStatus::find($this->statuses['todo'])->nextStatuses()->sync([$this->statuses['in_progress']]);

    transitionTask($this->task, $this->statuses['done'])->assertUnprocessable();
    transitionTask($this->task, $this->statuses['in_progress'])->assertOk();
});

test('cannot transition to an inactive status', function () {
    $inactive = TaskStatus::factory()->inactive()->category(TaskStatus::CATEGORY_IN_PROGRESS)->create();

    transitionTask($this->task, $inactive->id)->assertUnprocessable();
});

/**
 * Archive / restore
 */
test('archiving hides a task from the default list and blocks edits', function () {
    $this->deleteJson(route('task.destroy', $this->task->id), ['reason' => 'Duplicate'])->assertOk();

    $this->getJson(route('task.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('task.index', ['archived' => 'only']))->assertJsonCount(1, 'data');
    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload(['lock_version' => 1]))->assertUnprocessable();
    transitionTask($this->task, $this->statuses['in_progress'])->assertUnprocessable();

    $this->assertDatabaseHas('tasks', ['id' => $this->task->id]);
    expect($this->task->activities()->where('event', 'archived')->value('reason'))->toBe('Duplicate');
});

test('a task with active subtasks cannot be archived', function () {
    Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $this->task->id]);

    $this->deleteJson(route('task.destroy', $this->task->id))->assertUnprocessable();
});

test('can restore an archived task', function () {
    $this->task->update(['archived_at' => now()]);

    $this->postJson(route('task.restore', $this->task->id))->assertOk()->assertJsonPath('data.archived_at', null);
});

test('restoring needs the archive permission, not create', function () {
    $this->task->update(['archived_at' => now()]);
    restrictTaskUser($this->user, ['task.access', 'task.create', 'all.task.access', 'all.company.access', 'all.branch.access']);

    $this->postJson(route('task.restore', $this->task->id))->assertForbidden();
});

/**
 * Visibility and scope
 */
test('without all task access a user only sees tasks they are involved in', function () {
    restrictTaskUser($this->user);
    $created = Task::factory()->create(['company_id' => $this->company->id]);
    $byOther = Task::factory()->createdBy($this->otherUser);
    $assigned = $byOther->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
    $supporting = $byOther->create(['company_id' => $this->company->id]);
    $supporting->members()->attach($this->employee->id);
    $following = $byOther->create(['company_id' => $this->company->id]);
    $following->followers()->attach($this->employee->id);

    $ids = collect($this->getJson(route('task.index'))->assertOk()->json('data'))->pluck('id');

    expect($ids->sort()->values()->all())->toBe(collect([$created->id, $assigned->id, $supporting->id, $following->id])->sort()->values()->all());
    $this->getJson(route('task.show', $this->task->id))->assertNotFound();
    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload(['lock_version' => 0]))->assertNotFound();
});

test('department superiors see tasks of their department', function () {
    restrictTaskUser($this->user);
    $department = Department::factory()->create(['company_id' => $this->company->id]);
    DB::table('department_superiors')->insert(['department_id' => $department->id, 'employee_id' => $this->employee->id, 'type' => 1, 'is_active' => true]);
    $departmentTask = Task::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, 'department_id' => $department->id]);

    $this->getJson(route('task.show', $departmentTask->id))->assertOk();
});

test('all task access is still limited to the user company scope', function () {
    restrictTaskUser($this->user, ['task.access', 'all.task.access']);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    $otherTask = Task::factory()->createdBy($this->otherUser)->create(['company_id' => Company::factory()->create()->id]);

    $this->getJson(route('task.show', $this->task->id))->assertOk();
    $this->getJson(route('task.show', $otherTask->id))->assertNotFound();
});

test('a follower can view but not manage a task', function () {
    restrictTaskUser($this->user);
    $this->task->followers()->attach($this->employee->id);

    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.abilities', ['manage' => false, 'transition' => false, 'review' => false, 'following' => true]);
    $this->putJson(route('task.update', $this->task->id), taskUpdatePayload(['lock_version' => 0]))->assertForbidden();
    transitionTask($this->task, $this->statuses['in_progress'])->assertForbidden();
});

test('a supporting member can move the task through its workflow', function () {
    restrictTaskUser($this->user);
    $this->task->members()->attach($this->employee->id);

    transitionTask($this->task, $this->statuses['in_progress'])->assertOk();
});

test('a parent the user cannot see is not exposed through a subtask', function () {
    restrictTaskUser($this->user);
    $child = Task::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, 'parent_id' => $this->task->id, 'assignee_id' => $this->employee->id]);

    $this->getJson(route('task.show', $child->id))
        ->assertOk()
        ->assertJsonPath('data.parent', null);
});

test('task endpoints require task permissions', function () {
    restrictTaskUser($this->user, []);

    $this->getJson(route('task.index'))->assertForbidden();
    $this->postJson(route('task.store'), taskPayload())->assertForbidden();
});

/**
 * Followers, activity and lookups
 */
test('a user can follow and unfollow a task', function () {
    $this->postJson(route('task.follow', $this->task->id))->assertOk()->assertJsonPath('data.followers.0.id', $this->employee->id);
    $this->postJson(route('task.follow', $this->task->id))->assertOk();
    expect($this->task->followers()->count())->toBe(1);

    $this->deleteJson(route('task.unfollow', $this->task->id))->assertOk()->assertJsonCount(0, 'data.followers');
});

test('can list task activity history', function () {
    transitionTask($this->task, $this->statuses['in_progress'])->assertOk();

    $this->getJson(route('task.activities', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.0.event', 'status_changed')
        ->assertJsonPath('data.0.changes.task_status_id.to.id', $this->statuses['in_progress']);
});

test('assignable employees are active and belong to the task company', function () {
    $active = Employee::factory()->create(['company_id' => $this->company->id, 'name' => 'Zed Active']);
    Employee::factory()->create(['company_id' => $this->company->id, 'is_active' => false]);
    Employee::factory()->create(['company_id' => Company::factory()->create()->id]);

    $ids = collect($this->getJson(route('task.assignable-employees', ['company_id' => $this->company->id]))->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($active->id, $this->employee->id)->toHaveCount(2);
});

test('active tasks lookup excludes archived tasks and the given task', function () {
    $other = Task::factory()->create(['company_id' => $this->company->id]);
    Task::factory()->archived()->create(['company_id' => $this->company->id]);

    $this->getJson(route('task.active', ['exclude_id' => $this->task->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $other->id);
});

/**
 * Summary and involvement filters
 */
test('the summary counts open, active, overdue, upcoming and recently completed tasks', function () {
    $base = ['company_id' => $this->company->id, 'start_date' => null];
    Task::factory()->create([...$base, 'task_status_id' => $this->statuses['in_progress'], 'due_date' => now()->subDay()->toDateString()]);
    Task::factory()->create([...$base, 'due_date' => now()->addDays(3)->toDateString()]);
    Task::factory()->create([...$base, 'task_status_id' => $this->statuses['done'], 'completed_at' => now()->subDay(), 'due_date' => now()->subDays(2)->toDateString()]);
    Task::factory()->archived()->create([...$base, 'due_date' => now()->subDay()->toDateString()]);

    $this->getJson(route('task.summary'))
        ->assertOk()
        ->assertJsonPath('data', [
            'open' => 3,
            'in_progress' => 1,
            'overdue' => 1,
            'due_this_week' => 1,
            'completed_this_week' => 1,
        ]);
});

test('can filter tasks by the current user involvement', function (string $involvement) {
    $byOther = Task::factory()->createdBy($this->otherUser);
    $assigned = $byOther->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
    $following = $byOther->create(['company_id' => $this->company->id]);
    $following->followers()->attach($this->employee->id);
    $created = Task::factory()->create(['company_id' => $this->company->id]);

    $expected = ['assigned' => $assigned, 'following' => $following, 'created' => $created][$involvement];

    $this->getJson(route('task.index', ['involvement' => $involvement]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $expected->id);
})->with(['assigned', 'following', 'created']);

test('can filter tasks completed since a date', function () {
    $recent = Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => $this->statuses['done'], 'completed_at' => now()->subDay()]);
    Task::factory()->create(['company_id' => $this->company->id, 'task_status_id' => $this->statuses['done'], 'completed_at' => now()->subDays(20)]);

    $this->getJson(route('task.index', ['completed_from' => now()->subDays(7)->toDateString()]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $recent->id);
});

test('validation messages use readable field names', function () {
    $this->postJson(route('task.store'), ['title' => 'Bad estimate', 'estimate_minutes' => 'lots'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.estimate_minutes.0', 'The estimate field must be an integer.');
});
