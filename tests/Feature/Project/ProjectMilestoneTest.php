<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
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
    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $this->milestone = ProjectMilestone::factory()->create(['project_id' => $this->project->id, 'name' => 'Beta release']);
});

function milestoneTask(Project $project, ?ProjectMilestone $milestone, string $category, array $attributes = []): Task
{
    return Task::factory()->create([
        'company_id' => $project->company_id,
        'project_id' => $project->id,
        'milestone_id' => $milestone?->id,
        'task_status_id' => test()->statuses[$category],
        ...$attributes,
    ])->refresh();
}

function onlyProjectPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

test('a project manager can add milestones, listed by target date', function () {
    $this->postJson(route('project.milestone.store', $this->project->id), [
        'name' => 'Kick-off',
        'due_date' => now()->addDay()->toDateString(),
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Kick-off')
        ->assertJsonPath('data.is_completed', false)
        ->assertJsonPath('data.task_stats.total', 0);

    $this->postJson(route('project.milestone.store', $this->project->id), ['name' => 'Someday'])->assertCreated();

    $this->getJson(route('project.milestone.index', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Kick-off')
        ->assertJsonPath('data.1.name', 'Beta release')
        ->assertJsonPath('data.2.name', 'Someday');

    expect($this->project->activities()->pluck('event')->all())->toContain('milestone_added');
});

test('milestone progress counts its tasks like project progress', function () {
    milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_DONE);
    milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_TODO, ['due_date' => now()->subDay()->toDateString()]);
    milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_CANCELLED);
    milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_DONE, ['archived_at' => now()]);
    milestoneTask($this->project, null, TaskStatus::CATEGORY_TODO);

    $this->getJson(route('project.milestone.index', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.0.task_stats', [
            'total' => 3, 'open' => 1, 'done' => 1, 'cancelled' => 1, 'overdue' => 1, 'percent' => 50,
        ]);
});

test('a milestone completes only when its tasks are closed and can be reopened', function () {
    $task = milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_TODO);

    $this->putJson(route('project.milestone.update', [$this->project->id, $this->milestone->id]), ['is_completed' => true])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Close or move the 1 open task of this milestone first.');

    $task->update(['task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE]]);

    $this->putJson(route('project.milestone.update', [$this->project->id, $this->milestone->id]), ['is_completed' => true])
        ->assertOk()
        ->assertJsonPath('data.is_completed', true)
        ->assertJsonPath('data.completedBy.name', $this->user->name);

    $this->putJson(route('project.milestone.update', [$this->project->id, $this->milestone->id]), ['is_completed' => false])
        ->assertOk()
        ->assertJsonPath('data.completed_at', null);

    expect($this->project->activities()->pluck('event')->all())->toContain('milestone_completed', 'milestone_reopened');
});

test('renaming and moving a milestone date is recorded', function () {
    $this->putJson(route('project.milestone.update', [$this->project->id, $this->milestone->id]), [
        'name' => 'Public beta',
        'due_date' => '2026-12-01',
    ])->assertOk()->assertJsonPath('data.name', 'Public beta');

    $activity = $this->project->activities()->where('event', 'milestone_updated')->first();
    expect($activity->changes['name'])->toBe(['from' => 'Beta release', 'to' => 'Public beta'])
        ->and($activity->changes['due_date']['to'])->toBe('2026-12-01');
});

test('a milestone past its date is overdue and counted on the project', function () {
    $this->milestone->update(['due_date' => now()->subDays(2)->toDateString()]);
    ProjectMilestone::factory()->completed()->create(['project_id' => $this->project->id, 'due_date' => now()->subDays(5)->toDateString()]);

    $this->getJson(route('project.milestone.index', $this->project->id))
        ->assertJsonPath('data.0.is_overdue', false)
        ->assertJsonPath('data.1.is_overdue', true);

    $this->getJson(route('project.show', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.milestone_stats', ['total' => 2, 'completed' => 1, 'overdue' => 1, 'oldest_overdue_date' => now()->subDays(2)->toDateString()]);
});

test('removing a milestone keeps its tasks and records the unlink', function () {
    $task = milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_TODO);

    $this->deleteJson(route('project.milestone.destroy', [$this->project->id, $this->milestone->id]))->assertOk();

    expect($task->refresh()->milestone_id)->toBeNull()
        ->and($task->project_id)->toBe($this->project->id)
        ->and($task->activities()->where('event', 'updated')->first()->changes['milestone_id']['from']['name'])->toBe('Beta release')
        ->and($this->project->activities()->where('event', 'milestone_removed')->exists())->toBeTrue();
});

test('only project managers change milestones, and archived projects are read-only', function () {
    $other = Project::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $other->members()->attach($this->employee->id);
    $milestone = ProjectMilestone::factory()->create(['project_id' => $other->id]);
    onlyProjectPermissions($this->user, ['project.access', 'project.edit']);

    $this->getJson(route('project.milestone.index', $other->id))->assertOk()->assertJsonCount(1, 'data');
    $this->postJson(route('project.milestone.store', $other->id), ['name' => 'Mine'])->assertForbidden();
    $this->putJson(route('project.milestone.update', [$other->id, $milestone->id]), ['name' => 'Mine'])->assertForbidden();

    $this->project->update(['archived_at' => now()]);
    $this->postJson(route('project.milestone.store', $this->project->id), ['name' => 'Late'])->assertUnprocessable();
});

test('milestones of hidden projects and of other projects cannot be reached', function () {
    $hidden = Project::factory()->createdBy(createUser())->create();
    $hiddenMilestone = ProjectMilestone::factory()->create(['project_id' => $hidden->id]);
    onlyProjectPermissions($this->user, ['project.access', 'project.edit']);

    $this->getJson(route('project.milestone.index', $hidden->id))->assertNotFound();
    $this->putJson(route('project.milestone.update', [$this->project->id, $hiddenMilestone->id]), ['name' => 'X'])->assertNotFound();
});

test('a task can join an open milestone of its own project only', function () {
    $task = milestoneTask($this->project, null, TaskStatus::CATEGORY_TODO);
    $foreign = ProjectMilestone::factory()->create();

    $this->putJson(route('task.update', $task->id), ['milestone_id' => $foreign->id, 'lock_version' => $task->lock_version])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['milestone_id' => 'The milestone must belong to the task\'s project.']);

    $this->putJson(route('task.update', $task->id), ['milestone_id' => $this->milestone->id, 'lock_version' => $task->lock_version])
        ->assertOk()
        ->assertJsonPath('data.milestone.name', 'Beta release');

    $closed = ProjectMilestone::factory()->completed()->create(['project_id' => $this->project->id]);
    $this->putJson(route('task.update', $task->id), ['milestone_id' => $closed->id, 'lock_version' => $task->refresh()->lock_version])
        ->assertJsonValidationErrors('milestone_id');

    expect($task->activities()->where('event', 'updated')->latest('id')->first()->changes['milestone_id']['to']['name'])->toBe('Beta release');
});

test('creating a task with a milestone and subtasks inheriting it', function () {
    $response = $this->postJson(route('task.store'), [
        'title' => 'Ship the beta',
        'project_id' => $this->project->id,
        'milestone_id' => $this->milestone->id,
        'subtasks' => [['title' => 'Write release notes']],
    ])->assertCreated()->assertJsonPath('data.milestone_id', $this->milestone->id);

    $parentId = $response->json('data.id');
    expect(Task::where('parent_id', $parentId)->value('milestone_id'))->toBe($this->milestone->id);

    $this->postJson(route('task.subtask.store', $parentId), ['title' => 'Smoke test'])
        ->assertCreated()
        ->assertJsonPath('data.milestone_id', $this->milestone->id);

    $this->postJson(route('task.store'), ['title' => 'No project', 'milestone_id' => $this->milestone->id])
        ->assertJsonValidationErrors('milestone_id');
});

test('moving a task to another project drops its old milestone', function () {
    $task = milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_TODO);
    $other = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);

    $this->putJson(route('task.update', $task->id), ['project_id' => $other->id, 'lock_version' => $task->lock_version])
        ->assertOk()
        ->assertJsonPath('data.milestone_id', null);
});

test('the task list filters by milestone', function () {
    $inMilestone = milestoneTask($this->project, $this->milestone, TaskStatus::CATEGORY_TODO);
    milestoneTask($this->project, null, TaskStatus::CATEGORY_TODO);

    $this->getJson(route('task.index', ['milestone_id' => $this->milestone->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inMilestone->id)
        ->assertJsonPath('data.0.milestone.name', 'Beta release');
});

test('the milestone picker lists open milestones of visible projects for task users', function () {
    ProjectMilestone::factory()->completed()->create(['project_id' => $this->project->id]);
    $hidden = ProjectMilestone::factory()->create(['project_id' => Project::factory()->createdBy(createUser())->create()->id]);
    onlyProjectPermissions($this->user, ['task.access']);

    $this->getJson(route('project.milestone.active', ['project_id' => $this->project->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Beta release');

    $this->getJson(route('project.milestone.active', ['project_id' => $hidden->project_id]))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
