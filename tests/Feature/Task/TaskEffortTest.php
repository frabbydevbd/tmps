<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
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
});

function effortTask(array $attributes = []): Task
{
    return Task::factory()->create(['company_id' => test()->company->id, ...$attributes]);
}

test('a task can be created with story points', function () {
    $this->postJson(route('task.store'), [
        'title' => 'Payroll export',
        'company_id' => $this->company->id,
        'estimate_minutes' => 14 * 60,
        'story_points' => 8,
    ])
        ->assertCreated()
        ->assertJsonPath('data.story_points', 8)
        ->assertJsonPath('data.estimate_minutes', 840);
});

test('story points can be changed inline and the change is recorded', function () {
    $task = effortTask(['story_points' => 3]);

    $this->patchJson(route('task.update', $task->id), ['story_points' => 5, 'lock_version' => 0])
        ->assertOk()
        ->assertJsonPath('data.story_points', 5);

    $activity = $task->activities()->where('event', 'updated')->latest('id')->first();
    expect($activity->changes['story_points'])->toBe(['from' => 3, 'to' => 5]);

    $this->patchJson(route('task.update', $task->id), ['story_points' => null, 'lock_version' => 1])
        ->assertOk()
        ->assertJsonPath('data.story_points', null);
});

test('story points must be a whole number within the limit', function (mixed $points) {
    $task = effortTask();

    $this->patchJson(route('task.update', $task->id), ['story_points' => $points, 'lock_version' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('story_points');
})->with([-1, Task::MAX_STORY_POINTS + 1, 2.5, 'many']);

test('duplicates keep the story points', function () {
    $task = effortTask(['story_points' => 13]);

    $response = $this->postJson(route('task.duplicate', $task->id))->assertCreated();

    expect(Task::find($response->json('data.id'))->story_points)->toBe(13);
});

test('the list can be sorted by story points', function () {
    effortTask(['story_points' => 2]);
    effortTask(['story_points' => 8]);
    effortTask(['story_points' => 5]);

    $points = collect($this->getJson(route('task.index', ['sort_by' => 'story_points', 'sort_direction' => 'desc']))
        ->assertOk()
        ->json('data'))->pluck('story_points')->all();

    expect($points)->toBe([8, 5, 2]);
});

test('a task shows the time everyone logged on it', function () {
    $task = effortTask(['estimate_minutes' => 14 * 60, 'story_points' => 8]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'minutes' => 180]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'minutes' => 60]);
    TimeEntry::factory()->create(['minutes' => 500]);

    $this->getJson(route('task.show', $task->id))
        ->assertOk()
        ->assertJsonPath('data.logged_minutes', 240)
        ->assertJsonPath('data.estimate_minutes', 840)
        ->assertJsonPath('data.story_points', 8);

    $listed = collect($this->getJson(route('task.index'))->json('data'))->firstWhere('id', $task->id);
    expect($listed['logged_minutes'])->toBe(240);

    $card = collect($this->getJson(route('task.board'))->json('data.columns'))->flatMap(fn ($column) => $column['tasks'])->firstWhere('id', $task->id);
    expect($card['logged_minutes'])->toBe(240);
});

test('a task without logged time reports zero', function () {
    $task = effortTask();

    $this->getJson(route('task.show', $task->id))->assertOk()->assertJsonPath('data.logged_minutes', 0);
});
