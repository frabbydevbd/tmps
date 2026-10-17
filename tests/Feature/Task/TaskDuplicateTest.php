<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\Task\TaskTag;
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
    $this->parent = Task::factory()->create(['company_id' => $this->company->id]);
    [$this->assignee, $this->member, $this->follower] = Employee::factory()->count(3)->create(['company_id' => $this->company->id])->all();
    $this->blocker = Task::factory()->create(['company_id' => $this->company->id]);

    $this->source = Task::factory()->create([
        'company_id' => $this->company->id,
        'parent_id' => $this->parent->id,
        'title' => 'Monthly report',
        'assignee_id' => $this->assignee->id,
        'task_status_id' => $this->statuses['in_progress'],
        'start_date' => '2026-11-01',
        'due_date' => '2026-11-05',
    ]);
    $this->source->members()->attach($this->member->id);
    $this->source->followers()->attach($this->follower->id);
    $this->source->tags()->attach(TaskTag::create(['company_id' => $this->company->id, 'name' => 'finance', 'color' => '#000'])->id);
    $this->source->checklistItems()->create(['title' => 'Collect numbers', 'is_completed' => true, 'display_order' => 1]);
    $this->source->blockedBy()->attach($this->blocker->id);
    $this->child = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $this->source->id, 'title' => 'Draft charts']);
    Task::factory()->archived()->create(['company_id' => $this->company->id, 'parent_id' => $this->source->id, 'title' => 'Old step']);
});

function duplicateTask(Task $task, array $options = [])
{
    return test()->postJson(route('task.duplicate', $task->id), $options);
}

test('a plain duplicate copies the core fields only and starts fresh', function () {
    $response = duplicateTask($this->source)->assertCreated();
    $copy = Task::find($response->json('data.id'));

    expect($copy->title)->toBe('Copy of Monthly report')
        ->and($copy->parent_id)->toBe($this->parent->id)
        ->and($copy->task_status_id)->toBe($this->statuses['todo'])
        ->and($copy->origin_type)->toBe('duplicate')
        ->and($copy->origin_id)->toBe($this->source->id)
        ->and($copy->assignee_id)->toBeNull()
        ->and($copy->due_date)->toBeNull()
        ->and($copy->checklistItems()->count())->toBe(0)
        ->and($copy->children()->count())->toBe(0)
        ->and($copy->tags()->count())->toBe(0)
        ->and($copy->blockedBy()->count())->toBe(0)
        ->and($this->source->activities()->where('event', 'duplicated')->exists())->toBeTrue();
});

test('a full duplicate copies the chosen parts', function () {
    $response = duplicateTask($this->source, [
        'title' => 'December report',
        'include_subtasks' => true,
        'include_checklist' => true,
        'include_assignees' => true,
        'include_followers' => true,
        'include_tags' => true,
        'include_dates' => true,
        'include_dependencies' => true,
    ])->assertCreated()->assertJsonPath('message', 'Task duplicated.');

    $copy = Task::find($response->json('data.id'));
    expect($copy->title)->toBe('December report')
        ->and($copy->assignee_id)->toBe($this->assignee->id)
        ->and($copy->members()->pluck('employees.id')->all())->toBe([$this->member->id])
        ->and($copy->followers()->pluck('employees.id')->all())->toBe([$this->follower->id])
        ->and($copy->tags()->pluck('name')->all())->toBe(['finance'])
        ->and($copy->due_date->toDateString())->toBe('2026-11-05')
        ->and($copy->checklistItems()->first()->is_completed)->toBeFalse()
        ->and($copy->children()->pluck('title')->all())->toBe(['Draft charts'])
        ->and($copy->blockedBy()->pluck('tasks.id')->all())->toBe([$this->blocker->id]);
});

test('people who can no longer be assigned are skipped and reported', function () {
    $this->assignee->update(['is_active' => false]);

    duplicateTask($this->source, ['include_assignees' => true])
        ->assertCreated()
        ->assertJsonPath('data.assignee_id', null)
        ->assertJsonPath('message', 'Task duplicated. 1 person was not copied because they are inactive or outside your access.');
});

test('subtasks the user cannot see are not copied', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.create', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $mine = Task::factory()->create(['company_id' => $this->company->id, 'title' => 'Mine']);
    Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id, 'parent_id' => $mine->id, 'title' => 'Hidden child']);
    Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $mine->id, 'title' => 'Visible child']);

    $copyId = duplicateTask($mine, ['include_subtasks' => true])->assertCreated()->json('data.id');

    expect(Task::find($copyId)->children()->pluck('title')->all())->toBe(['Visible child']);
});

test('retrying a duplicate with the same request id returns the same copy', function () {
    $options = ['request_id' => 'dup-1'];

    $first = duplicateTask($this->source, $options)->json('data.id');
    $second = duplicateTask($this->source, $options)->json('data.id');

    expect($second)->toBe($first)
        ->and(Task::where('origin_type', 'duplicate')->count())->toBe(1);
});

test('duplicating needs the create permission', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'all.task.access', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    duplicateTask($this->source)->assertForbidden();
});
