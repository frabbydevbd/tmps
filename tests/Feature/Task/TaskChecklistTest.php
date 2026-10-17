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
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->task = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
});

function addChecklistItem(Task $task, string $title = 'Write release notes')
{
    return test()->postJson(route('task.checklist.store', $task->id), ['title' => $title]);
}

function limitChecklistUser(): void
{
    $user = test()->user;
    $user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

test('can add checklist items in order and see them on the task', function () {
    addChecklistItem($this->task, 'First')->assertCreated()->assertJsonPath('data.display_order', 1);
    addChecklistItem($this->task, 'Second')->assertCreated()->assertJsonPath('data.display_order', 2);

    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.checklist.0.title', 'First')
        ->assertJsonPath('data.checklist.1.title', 'Second')
        ->assertJsonPath('data.progress', ['percent' => 0, 'completed' => 0, 'total' => 2]);
});

test('completing and reopening an item records who and when', function () {
    $itemId = addChecklistItem($this->task)->json('data.id');

    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => true])
        ->assertOk()
        ->assertJsonPath('data.is_completed', true)
        ->assertJsonPath('data.completedBy.name', $this->user->name);

    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => false])
        ->assertOk()
        ->assertJsonPath('data.completed_at', null);

    expect($this->task->activities()->pluck('event')->all())
        ->toContain('checklist_item_added', 'checklist_item_completed', 'checklist_item_reopened');
});

test('can rename, remove and reorder checklist items', function () {
    $first = addChecklistItem($this->task, 'First')->json('data.id');
    $second = addChecklistItem($this->task, 'Second')->json('data.id');

    $this->putJson(route('task.checklist.update', [$this->task->id, $first]), ['title' => 'Renamed'])->assertOk();
    $this->postJson(route('task.checklist.reorder', $this->task->id), ['item_ids' => [$second, $first]])
        ->assertOk()
        ->assertJsonPath('data.0.id', $second)
        ->assertJsonPath('data.1.title', 'Renamed');

    $this->postJson(route('task.checklist.reorder', $this->task->id), ['item_ids' => [$second]])->assertUnprocessable();

    $this->deleteJson(route('task.checklist.destroy', [$this->task->id, $first]))->assertOk();
    expect($this->task->checklistItems()->pluck('id')->all())->toBe([$second])
        ->and($this->task->activities()->pluck('event')->all())->toContain('checklist_item_renamed', 'checklist_item_removed');
});

test('an item cannot be changed through another task', function () {
    $itemId = addChecklistItem($this->task)->json('data.id');
    $otherTask = Task::factory()->create(['company_id' => $this->company->id]);

    $this->putJson(route('task.checklist.update', [$otherTask->id, $itemId]), ['is_completed' => true])->assertNotFound();
    $this->deleteJson(route('task.checklist.destroy', [$otherTask->id, $itemId]))->assertNotFound();
});

test('a task cannot be completed while checklist items are open', function () {
    $itemId = addChecklistItem($this->task)->json('data.id');

    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses['done']])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Complete all checklist items first.');

    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => true])->assertOk();
    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses['done']])->assertOk();
});

test('progress counts done subtasks and completed items and ignores cancelled and archived subtasks', function () {
    $base = ['company_id' => $this->company->id, 'parent_id' => $this->task->id];
    Task::factory()->create([...$base, 'task_status_id' => $this->statuses['done']]);
    Task::factory()->create([...$base, 'task_status_id' => $this->statuses['in_progress']]);
    Task::factory()->create([...$base, 'task_status_id' => $this->statuses['cancelled']]);
    Task::factory()->archived()->create($base);
    $itemId = addChecklistItem($this->task)->json('data.id');
    addChecklistItem($this->task, 'Second');
    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => true]);

    $this->getJson(route('task.show', $this->task->id))
        ->assertJsonPath('data.progress', ['percent' => 50, 'completed' => 2, 'total' => 4]);

    $this->getJson(route('task.index', ['root_only' => 1]))
        ->assertJsonPath('data.0.progress.percent', 50);
});

test('a done task is always fully complete', function () {
    $this->task->update(['task_status_id' => $this->statuses['done']]);

    $this->getJson(route('task.show', $this->task->id))
        ->assertJsonPath('data.progress', ['percent' => 100, 'completed' => 0, 'total' => 0]);
});

test('supporting members may tick items but followers may not', function () {
    limitChecklistUser();
    $this->task->members()->attach($this->employee->id);
    $itemId = addChecklistItem($this->task)->assertCreated()->json('data.id');

    $this->task->members()->detach($this->employee->id);
    $this->task->followers()->attach($this->employee->id);

    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => true])->assertForbidden();
});

test('archived tasks have a read-only checklist', function () {
    $itemId = addChecklistItem($this->task)->json('data.id');
    $this->task->update(['archived_at' => now()]);

    addChecklistItem($this->task)->assertUnprocessable();
    $this->putJson(route('task.checklist.update', [$this->task->id, $itemId]), ['is_completed' => true])->assertUnprocessable();
});
