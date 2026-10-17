<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskTemplate;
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

function templatePayload(array $overrides = []): array
{
    return [
        'company_id' => test()->company->id,
        'name' => 'New joiner onboarding',
        'task_title' => 'Onboard new joiner',
        'priority' => Task::PRIORITY_HIGH,
        'estimate_minutes' => 240,
        'due_in_days' => 5,
        'tags' => ['Onboarding', 'HR'],
        'checklist' => ['Order laptop', ' Create accounts '],
        'subtasks' => [['title' => 'Book induction', 'priority' => Task::PRIORITY_MEDIUM, 'due_in_days' => 2]],
        'is_active' => true,
        ...$overrides,
    ];
}

function scopeTemplateUser(array $slugs): void
{
    $user = test()->user;
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
    DB::table('user_company_scopes')->insert(['user_id' => $user->id, 'company_id' => test()->company->id]);
}

test('can create, list, update and delete a template', function () {
    $id = $this->postJson(route('task-template.store'), templatePayload())
        ->assertCreated()
        ->assertJsonPath('data.tags', ['onboarding', 'hr'])
        ->assertJsonPath('data.checklist', ['Order laptop', 'Create accounts'])
        ->json('data.id');

    $this->getJson(route('task-template.index'))->assertOk()->assertJsonPath('data.0.name', 'New joiner onboarding');
    $this->putJson(route('task-template.update', $id), templatePayload(['name' => 'Onboarding v2']))
        ->assertOk()
        ->assertJsonPath('data.name', 'Onboarding v2');
    $this->deleteJson(route('task-template.destroy', $id))->assertOk();
});

test('shared templates need access to every company', function () {
    scopeTemplateUser(['task-template.access', 'task-template.create']);

    $this->postJson(route('task-template.store'), templatePayload(['company_id' => null]))->assertForbidden();
    $this->postJson(route('task-template.store'), templatePayload())->assertCreated();
});

test('a template used by tasks cannot be deleted', function () {
    $template = TaskTemplate::factory()->create(['company_id' => $this->company->id]);
    Task::factory()->create(['company_id' => $this->company->id, 'origin_type' => 'template', 'origin_id' => $template->id]);

    $this->deleteJson(route('task-template.destroy', $template->id))->assertUnprocessable();
});

test('active templates for a company include shared ones only', function () {
    $own = TaskTemplate::factory()->create(['company_id' => $this->company->id]);
    $shared = TaskTemplate::factory()->create();
    TaskTemplate::factory()->create(['company_id' => Company::factory()->create()->id]);
    TaskTemplate::factory()->inactive()->create(['company_id' => $this->company->id]);

    $ids = collect($this->getJson(route('task-template.active', ['company_id' => $this->company->id]))->assertOk()->json('data'))->pluck('id');

    expect($ids->sort()->values()->all())->toBe(collect([$own->id, $shared->id])->sort()->values()->all());
});

test('a draft fills the form from the template without saving anything', function () {
    $template = TaskTemplate::factory()->create(['company_id' => $this->company->id]);

    $this->getJson(route('task-template.draft', $template->id))
        ->assertOk()
        ->assertJsonPath('data.template_id', $template->id)
        ->assertJsonPath('data.title', $template->task_title)
        ->assertJsonPath('data.due_date', today()->addDays(5)->toDateString())
        ->assertJsonPath('data.subtasks.0.due_date', today()->addDays(2)->toDateString())
        ->assertJsonPath('data.checklist', ['Prepare', 'Review']);

    expect(Task::count())->toBe(0);
});

test('creating a task with checklist and subtasks records the template origin', function () {
    $template = TaskTemplate::factory()->create(['company_id' => $this->company->id]);
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);

    $response = $this->postJson(route('task.store'), [
        'template_id' => $template->id,
        'company_id' => $this->company->id,
        'title' => 'Onboard Nadia',
        'priority' => Task::PRIORITY_HIGH,
        'checklist' => ['Order laptop', 'Create accounts'],
        'subtasks' => [
            ['title' => 'Book induction', 'due_date' => today()->addDays(2)->toDateString(), 'assignee_id' => $assignee->id],
            ['title' => 'Assign a buddy'],
        ],
    ])->assertCreated();

    $task = Task::find($response->json('data.id'));
    expect($task->origin_type)->toBe('template')
        ->and($task->origin_id)->toBe($template->id)
        ->and($task->checklistItems()->pluck('title')->all())->toBe(['Order laptop', 'Create accounts'])
        ->and($task->children()->pluck('title')->all())->toBe(['Book induction', 'Assign a buddy'])
        ->and($task->children()->first()->assignee_id)->toBe($assignee->id)
        ->and($task->children()->first()->company_id)->toBe($this->company->id)
        ->and($task->activities()->first()->changes['origin']['to'])->toBe(['type' => 'template', 'id' => $template->id]);
    $response->assertJsonPath('data.progress.total', 4);
});

test('a template from another company cannot be used', function () {
    $template = TaskTemplate::factory()->create(['company_id' => Company::factory()->create()->id]);

    $this->postJson(route('task.store'), [
        'template_id' => $template->id,
        'company_id' => $this->company->id,
        'title' => 'Wrong template',
        'priority' => Task::PRIORITY_LOW,
    ])->assertUnprocessable();
});

test('subtasks in the request respect the nesting limit', function () {
    $parent = Task::factory()->create(['company_id' => $this->company->id]);
    for ($level = 2; $level < Task::MAX_DEPTH; $level++) {
        $parent = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $parent->id]);
    }

    $this->postJson(route('task.store'), [
        'company_id' => $this->company->id,
        'parent_id' => $parent->id,
        'title' => 'Too deep with children',
        'priority' => Task::PRIORITY_LOW,
        'subtasks' => [['title' => 'Child']],
    ])->assertUnprocessable();
});

test('the same request id never creates a second task', function () {
    $payload = [
        'company_id' => $this->company->id,
        'title' => 'Submitted twice',
        'priority' => Task::PRIORITY_LOW,
        'request_id' => 'c2a1f0b6-5d3e-4a3e-9f1e-1234567890ab',
    ];

    $first = $this->postJson(route('task.store'), $payload)->assertCreated()->json('data.id');
    $second = $this->postJson(route('task.store'), $payload)->assertCreated()->json('data.id');

    expect($second)->toBe($first)
        ->and(Task::where('title', 'Submitted twice')->count())->toBe(1);
});

test('checklist, subtasks and template cannot be sent when updating', function () {
    $task = Task::factory()->create(['company_id' => $this->company->id]);

    $this->putJson(route('task.update', $task->id), [
        'title' => $task->title,
        'priority' => Task::PRIORITY_LOW,
        'lock_version' => 0,
        'subtasks' => [['title' => 'Sneaky']],
    ])->assertUnprocessable()->assertJsonValidationErrors('subtasks');
});

test('a task can be saved as a template with its checklist and subtasks', function () {
    $task = Task::factory()->create([
        'company_id' => $this->company->id,
        'start_date' => today()->toDateString(),
        'due_date' => today()->addDays(10)->toDateString(),
    ]);
    $task->checklistItems()->create(['title' => 'Check backups', 'display_order' => 1]);
    Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $task->id, 'title' => 'Child step', 'start_date' => null, 'due_date' => today()->addDays(3)->toDateString()]);

    $this->postJson(route('task.save-as-template', $task->id), ['name' => 'Monthly maintenance'])
        ->assertCreated()
        ->assertJsonPath('data.company_id', $this->company->id)
        ->assertJsonPath('data.due_in_days', 10)
        ->assertJsonPath('data.checklist', ['Check backups'])
        ->assertJsonPath('data.subtasks.0.title', 'Child step')
        ->assertJsonPath('data.subtasks.0.due_in_days', 3);
});

test('without a company the picker offers shared templates and those of the user companies', function () {
    $own = TaskTemplate::factory()->create(['company_id' => $this->company->id]);
    $shared = TaskTemplate::factory()->create();
    TaskTemplate::factory()->create(['company_id' => Company::factory()->create()->id]);
    scopeTemplateUser(['task.access', 'task.create']);

    $ids = collect($this->getJson(route('task-template.active'))->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toBe([$own->id, $shared->id]);
});
