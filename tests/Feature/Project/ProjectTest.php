<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->otherUser = createUser();
    $this->project = Project::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id]);
});

/**
 * Restrict the acting user to the given permissions (no all.project.access).
 *
 * @param  array<int, string>  $slugs
 */
function restrictProjectUser(User $user, array $slugs = ['project.access', 'project.create', 'project.edit', 'project.destroy', 'task.access', 'task.create', 'task.edit']): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function changeProjectStatus(Project $project, string $status, ?string $reason = null)
{
    return test()->postJson(route('project.status', $project->id), array_filter(['status' => $status, 'reason' => $reason]));
}

function projectTask(Project $project, string $category, array $attributes = []): Task
{
    return Task::factory()->createdBy(test()->otherUser)->create([
        'company_id' => $project->company_id,
        'project_id' => $project->id,
        'task_status_id' => test()->statuses[$category],
        ...$attributes,
    ]);
}

/*
 * Creating and editing
 */

test('a new project is managed by its creator and filed under the manager organization', function () {
    $response = $this->postJson(route('project.store'), [
        'name' => 'Customer portal',
        'planned_start_date' => '2026-11-01',
        'planned_end_date' => '2026-12-15',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Customer portal')
        ->assertJsonPath('data.status.value', Project::STATUS_PLANNING)
        ->assertJsonPath('data.manager.id', $this->employee->id)
        ->assertJsonPath('data.company.id', $this->company->id)
        ->assertJsonPath('data.department.id', $this->department->id)
        ->assertJsonPath('data.abilities.manage', true);

    $project = Project::find($response->json('data.id'));
    expect($project->code)->toBe(Project::codeFor($project->id))
        ->and($project->activities()->pluck('event')->all())->toBe(['created']);
});

test('the organization comes from the chosen manager, never from the request', function () {
    $otherCompany = Company::factory()->create();
    $manager = Employee::factory()->create(['company_id' => $otherCompany->id]);
    $member = Employee::factory()->create(['company_id' => $this->company->id]);

    $this->postJson(route('project.store'), ['name' => 'Office move', 'company_id' => $this->company->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('company_id');

    $this->postJson(route('project.store'), ['name' => 'Office move', 'manager_id' => $manager->id, 'member_ids' => [$member->id]])
        ->assertCreated()
        ->assertJsonPath('data.company.id', $otherCompany->id)
        ->assertJsonPath('data.members.0.id', $member->id);
});

test('a manager is required when the creator is not an employee', function () {
    Passport::actingAs($this->otherUser);
    $this->otherUser->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->otherUser->role_id}:permissions");

    $this->postJson(route('project.store'), ['name' => 'No manager'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('manager_id');
});

test('the manager cannot also be listed as a member', function () {
    $this->postJson(route('project.store'), ['name' => 'Twice', 'member_ids' => [$this->employee->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('member_ids');
});

test('people outside the user company scope cannot be added', function () {
    restrictProjectUser($this->user);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    $outsider = Employee::factory()->create(['company_id' => Company::factory()->create()->id]);

    $this->postJson(route('project.store'), ['name' => 'Scoped', 'member_ids' => [$outsider->id]])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'One or more selected employees are inactive or outside your access.');
});

test('updates are tracked, guarded by lock_version and keep the manager out of members', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $newManager = Employee::factory()->create(['company_id' => $this->company->id]);
    $project->members()->attach($newManager->id);

    $this->patchJson(route('project.update', $project->id), ['name' => 'Renamed', 'manager_id' => $newManager->id, 'lock_version' => 0])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.manager.id', $newManager->id)
        ->assertJsonPath('data.members', [])
        ->assertJsonPath('data.lock_version', 1);

    $this->patchJson(route('project.update', $project->id), ['name' => 'Stale', 'lock_version' => 0])->assertStatus(409);

    $updated = $project->activities()->where('event', 'updated')->first();
    expect($updated->changes['manager_id']['to'])->toBe(['id' => $newManager->id, 'name' => $newManager->name])
        ->and($project->activities()->pluck('event')->all())->toContain('member_removed');
});

test('the planned end cannot be before the planned start', function () {
    $this->postJson(route('project.store'), ['name' => 'Backwards', 'planned_start_date' => '2026-12-01', 'planned_end_date' => '2026-11-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('planned_end_date');
});

/*
 * Visibility and management rights
 */

test('people see the projects they manage or belong to, but not others', function () {
    restrictProjectUser($this->user);
    $managed = Project::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $member = Project::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id]);
    $member->members()->attach($this->employee->id);

    $ids = collect($this->getJson(route('project.index'))->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toEqualCanonicalizing([$managed->id, $member->id]);

    $this->getJson(route('project.show', $this->project->id))->assertNotFound();
});

test('members can view a project but not change it', function () {
    restrictProjectUser($this->user);
    $this->project->members()->attach($this->employee->id);

    $this->getJson(route('project.show', $this->project->id))->assertOk()->assertJsonPath('data.abilities.manage', false);
    $this->patchJson(route('project.update', $this->project->id), ['name' => 'Mine now', 'lock_version' => 0])->assertForbidden();
    changeProjectStatus($this->project, Project::STATUS_ON_HOLD)->assertForbidden();
});

test('department superiors see and manage projects of their department', function () {
    restrictProjectUser($this->user);
    DB::table('department_superiors')->insert(['department_id' => $this->department->id, 'employee_id' => $this->employee->id, 'type' => 1, 'is_active' => true]);
    $project = Project::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);

    $this->getJson(route('project.show', $project->id))->assertOk()->assertJsonPath('data.abilities.manage', true);
});

test('all project access is limited to the user company scope', function () {
    restrictProjectUser($this->user, ['project.access', 'all.project.access']);
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    $elsewhere = Project::factory()->createdBy($this->otherUser)->create(['company_id' => Company::factory()->create()->id]);

    $this->getJson(route('project.show', $this->project->id))->assertOk();
    $this->getJson(route('project.show', $elsewhere->id))->assertNotFound();
});

test('project access needs the project permission', function () {
    restrictProjectUser($this->user, ['task.access']);

    $this->getJson(route('project.index'))->assertForbidden();
});

test('seeing a project does not open its tasks', function () {
    restrictProjectUser($this->user);
    $this->project->members()->attach($this->employee->id);
    projectTask($this->project, TaskStatus::CATEGORY_TODO);

    $this->getJson(route('project.show', $this->project->id))->assertOk()->assertJsonPath('data.task_stats.total', 1);
    $this->getJson(route('task.index', ['project_id' => $this->project->id]))->assertOk()->assertJsonCount(0, 'data');
});

/*
 * Status, archive and restore
 */

test('starting a project records its actual start date', function () {
    $this->project->update(['status' => Project::STATUS_PLANNING]);

    changeProjectStatus($this->project, Project::STATUS_ACTIVE)
        ->assertOk()
        ->assertJsonPath('data.status.value', Project::STATUS_ACTIVE)
        ->assertJsonPath('data.actual_start_date', now()->toDateString());
});

test('a project completes only when no open tasks remain', function () {
    $open = projectTask($this->project, TaskStatus::CATEGORY_IN_PROGRESS);

    changeProjectStatus($this->project, Project::STATUS_COMPLETED)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Close or move the 1 open task first.');

    $open->update(['task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE]]);
    changeProjectStatus($this->project, Project::STATUS_COMPLETED)
        ->assertOk()
        ->assertJsonPath('data.actual_end_date', now()->toDateString())
        ->assertJsonPath('data.allowed_statuses', [['value' => Project::STATUS_ACTIVE, 'label' => 'Active']]);
});

test('status moves follow the workflow; cancelling and reopening need a reason', function () {
    changeProjectStatus($this->project, Project::STATUS_PLANNING)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A project cannot move from Active to Planning.');

    changeProjectStatus($this->project, Project::STATUS_CANCELLED)->assertUnprocessable()->assertJsonValidationErrors('reason');
    changeProjectStatus($this->project, Project::STATUS_CANCELLED, 'Budget withdrawn')->assertOk();

    changeProjectStatus($this->project, Project::STATUS_ACTIVE)->assertUnprocessable()->assertJsonValidationErrors('reason');
    changeProjectStatus($this->project, Project::STATUS_ACTIVE, 'Budget is back')
        ->assertOk()
        ->assertJsonPath('data.actual_end_date', null);

    expect($this->project->activities()->pluck('event')->all())->toBe(['cancelled', 'reopened'])
        ->and($this->project->activities()->where('event', 'cancelled')->value('reason'))->toBe('Budget withdrawn');
});

test('archiving hides a project, keeps its tasks and makes it read-only until restored', function () {
    $task = projectTask($this->project, TaskStatus::CATEGORY_TODO);

    $this->deleteJson(route('project.destroy', $this->project->id), ['reason' => 'Merged into another project'])
        ->assertOk()
        ->assertJsonPath('data.archivedBy.name', $this->user->name);

    expect($task->fresh()->project_id)->toBe($this->project->id);
    $this->getJson(route('project.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('project.index', ['archived' => 'only']))->assertJsonCount(1, 'data');
    $this->patchJson(route('project.update', $this->project->id), ['name' => 'Nope', 'lock_version' => 0])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Restore this project before changing it.');

    $this->postJson(route('project.restore', $this->project->id))->assertOk()->assertJsonPath('data.archived_at', null);
    expect($this->project->activities()->pluck('event')->all())->toBe(['archived', 'restored']);
});

/*
 * Progress figures
 */

test('progress is done divided by all tasks except cancelled ones; archived tasks are left out', function () {
    projectTask($this->project, TaskStatus::CATEGORY_DONE);
    projectTask($this->project, TaskStatus::CATEGORY_DONE);
    projectTask($this->project, TaskStatus::CATEGORY_TODO, ['due_date' => now()->subDay()->toDateString()]);
    $blocked = projectTask($this->project, TaskStatus::CATEGORY_IN_PROGRESS);
    projectTask($this->project, TaskStatus::CATEGORY_CANCELLED);
    projectTask($this->project, TaskStatus::CATEGORY_TODO, ['archived_at' => now()]);
    $blocker = projectTask($this->project, TaskStatus::CATEGORY_TODO);
    $blocked->blockedBy()->attach($blocker->id);

    $this->getJson(route('project.show', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.task_stats', [
            'total' => 6,
            'open' => 3,
            'in_progress' => 1,
            'done' => 2,
            'cancelled' => 1,
            'overdue' => 1,
            'overdue_urgent' => 0,
            'blocked' => 1,
            'percent' => 40,
        ]);

    $this->getJson(route('project.index'))->assertJsonPath('data.0.task_stats.percent', 40);
});

test('the project list shows members and blocked work for each project', function () {
    $member = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->project->members()->attach($member->id);
    $blocked = projectTask($this->project, TaskStatus::CATEGORY_TODO);
    $blocked->blockedBy()->attach(projectTask($this->project, TaskStatus::CATEGORY_TODO)->id);

    $this->getJson(route('project.index'))
        ->assertOk()
        ->assertJsonPath('data.0.members.0.id', $member->id)
        ->assertJsonPath('data.0.task_stats.blocked', 1);
});

test('the project shows each assignee share of its tasks', function () {
    $assignee = Employee::factory()->create(['company_id' => $this->company->id]);
    projectTask($this->project, TaskStatus::CATEGORY_DONE, ['assignee_id' => $assignee->id]);
    projectTask($this->project, TaskStatus::CATEGORY_TODO, ['assignee_id' => $assignee->id, 'due_date' => now()->subDay()->toDateString()]);
    projectTask($this->project, TaskStatus::CATEGORY_CANCELLED, ['assignee_id' => $assignee->id]);
    projectTask($this->project, TaskStatus::CATEGORY_TODO, ['assignee_id' => $assignee->id, 'archived_at' => now()]);
    projectTask($this->project, TaskStatus::CATEGORY_TODO, ['assignee_id' => null]);

    $this->getJson(route('project.show', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.member_stats', [
            ['employee_id' => $assignee->id, 'total' => 3, 'open' => 1, 'done' => 1, 'overdue' => 1],
        ]);
});

test('a project without eligible tasks has no progress yet', function () {
    projectTask($this->project, TaskStatus::CATEGORY_CANCELLED);

    $this->getJson(route('project.show', $this->project->id))->assertJsonPath('data.task_stats.percent', null);
});

/*
 * Tasks in projects
 */

test('tasks can be created in a project and subtasks follow their parent', function () {
    $taskId = $this->postJson(route('task.store'), ['title' => 'Write the launch email', 'project_id' => $this->project->id])
        ->assertCreated()
        ->assertJsonPath('data.project.code', $this->project->code)
        ->json('data.id');

    $this->postJson(route('task.subtask.store', $taskId), ['title' => 'Draft the subject line'])
        ->assertCreated()
        ->assertJsonPath('data.project_id', $this->project->id);

    $this->getJson(route('task.index', ['project_id' => $this->project->id]))->assertJsonCount(2, 'data');
});

test('moving a task into a project is recorded in its history', function () {
    $task = Task::factory()->createdBy($this->user)->create(['company_id' => $this->company->id]);

    $this->patchJson(route('task.update', $task->id), ['project_id' => $this->project->id, 'lock_version' => 0])->assertOk();

    expect($task->activities()->where('event', 'updated')->value('changes'))->toBe([
        'project_id' => ['from' => null, 'to' => ['id' => $this->project->id, 'name' => $this->project->code]],
    ]);
});

test('tasks cannot join projects that are hidden, archived or closed', function () {
    restrictProjectUser($this->user);

    $this->postJson(route('task.store'), ['title' => 'Hidden', 'project_id' => $this->project->id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.project_id.0', 'The selected project was not found.');

    $archived = Project::factory()->archived()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $completed = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, 'status' => Project::STATUS_COMPLETED]);
    foreach ([$archived, $completed] as $project) {
        $this->postJson(route('task.store'), ['title' => 'Late', 'project_id' => $project->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.project_id.0', 'This project is archived or closed and cannot take new tasks.');
    }
});

test('the project picker lists only open projects the user can see', function () {
    $mine = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, 'name' => 'Alpha']);
    Project::factory()->archived()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, 'status' => Project::STATUS_CANCELLED]);
    restrictProjectUser($this->user);

    $this->getJson(route('project.active'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.code', $mine->code);
});

test('the project list filters by status, manager and involvement', function () {
    $managed = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, 'status' => Project::STATUS_ON_HOLD]);

    $this->getJson(route('project.index', ['status' => Project::STATUS_ON_HOLD]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $managed->id);
    $this->getJson(route('project.index', ['involvement' => 'managing']))->assertJsonCount(1, 'data');
    $this->getJson(route('project.index', ['manager_id' => $this->project->manager_id]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->project->id);
});
