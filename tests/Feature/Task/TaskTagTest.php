<?php

use App\Models\Authorization\Permission;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskTag;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
});

function taggedTaskPayload(array $tags, array $overrides = []): array
{
    return [
        'title' => 'Tagged task',
        'company_id' => test()->company->id,
        'priority' => Task::PRIORITY_MEDIUM,
        'tags' => $tags,
        ...$overrides,
    ];
}

test('tags are created on the fly, normalized and reused', function () {
    $this->postJson(route('task.store'), taggedTaskPayload(['Frontend', '  Release   Blocker ']))
        ->assertCreated()
        ->assertJsonPath('data.tags.0.name', 'frontend')
        ->assertJsonPath('data.tags.1.name', 'release blocker');

    $this->postJson(route('task.store'), taggedTaskPayload(['FRONTEND']))->assertCreated();

    expect(TaskTag::count())->toBe(2)
        ->and(TaskTag::where('name', 'frontend')->first()->tasks()->count())->toBe(2);
});

test('duplicate tag names in one request are rejected', function () {
    $this->postJson(route('task.store'), taggedTaskPayload(['ops', 'OPS']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tags.1');
});

test('tags belong to the task company', function () {
    $other = Company::factory()->create();
    $this->postJson(route('task.store'), taggedTaskPayload(['shared-name']))->assertCreated();
    $this->postJson(route('task.store'), taggedTaskPayload(['shared-name'], ['company_id' => $other->id]))->assertCreated();

    expect(TaskTag::withoutGlobalScopes()->where('name', 'shared-name')->pluck('company_id')->sort()->values()->all())
        ->toBe(collect([$this->company->id, $other->id])->sort()->values()->all());
});

test('changing tags is recorded in the history', function () {
    $task = Task::factory()->create(['company_id' => $this->company->id]);

    $this->putJson(route('task.update', $task->id), [
        ...taggedTaskPayload(['backend', 'api']),
        'title' => $task->title,
        'lock_version' => 0,
    ])->assertOk()->assertJsonCount(2, 'data.tags');

    $activity = $task->activities()->where('event', 'tags_changed')->first();
    expect($activity->changes['tags'])->toBe(['from' => [], 'to' => ['api', 'backend']]);
});

test('updating without the tags key keeps the existing tags', function () {
    $taskId = $this->postJson(route('task.store'), taggedTaskPayload(['keep-me']))->json('data.id');

    $this->putJson(route('task.update', $taskId), [
        'title' => 'Renamed',
        'company_id' => $this->company->id,
        'priority' => Task::PRIORITY_LOW,
        'lock_version' => 0,
    ])->assertOk()->assertJsonPath('data.tags.0.name', 'keep-me');
});

test('can filter tasks by tag', function () {
    $this->postJson(route('task.store'), taggedTaskPayload(['design'], ['title' => 'Design work']))->assertCreated();
    $this->postJson(route('task.store'), taggedTaskPayload(['backend'], ['title' => 'Backend work']))->assertCreated();

    $this->getJson(route('task.index', ['tag' => 'Design']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Design work');
});

test('the tag lookup only offers tags from companies the user can access', function () {
    $other = Company::factory()->create();
    TaskTag::create(['company_id' => $this->company->id, 'name' => 'mine', 'color' => '#000000']);
    TaskTag::create(['company_id' => $other->id, 'name' => 'theirs', 'color' => '#000000']);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);

    $this->getJson(route('task-tag.active'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'mine');
});
