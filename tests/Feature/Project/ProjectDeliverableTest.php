<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Models\Project\ProjectMilestone;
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
    deliverablePermissions($this->user, ['project.access', 'project.edit', 'all.company.access', 'all.branch.access']);
    Passport::actingAs($this->user);

    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $this->milestone = ProjectMilestone::factory()->create(['project_id' => $this->project->id]);

    $this->ownerEmployee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->owner = createUser(['employee_id' => $this->ownerEmployee->id]);
    deliverablePermissions($this->owner, ['project.access']);
    $this->project->members()->attach($this->ownerEmployee->id);
});

function deliverablePermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function moveDeliverable(Project $project, int $id, string $status, ?string $note = null)
{
    return test()->postJson(route('project.deliverable.status', [$project->id, $id]), array_filter(['status' => $status, 'note' => $note]));
}

test('a manager plans deliverables under milestones with an owner', function () {
    $this->postJson(route('project.deliverable.store', $this->project->id), [
        'name' => 'Signed-off UAT report',
        'milestone_id' => $this->milestone->id,
        'owner_id' => $this->ownerEmployee->id,
        'due_date' => now()->addWeek()->toDateString(),
    ])->assertCreated()
        ->assertJsonPath('data.status.value', 'planned')
        ->assertJsonPath('data.milestone.id', $this->milestone->id)
        ->assertJsonPath('data.owner.id', $this->ownerEmployee->id)
        ->assertJsonPath('data.abilities.statuses', ['in_progress', 'submitted']);

    $foreign = ProjectMilestone::factory()->create();
    $this->postJson(route('project.deliverable.store', $this->project->id), ['name' => 'X', 'milestone_id' => $foreign->id])
        ->assertJsonValidationErrors('milestone_id');

    expect($this->project->activities()->pluck('event')->all())->toContain('deliverable_added');
});

test('the owner works and submits; only a manager accepts or rejects with a reason', function () {
    $deliverable = ProjectDeliverable::factory()->create(['project_id' => $this->project->id, 'owner_id' => $this->ownerEmployee->id]);

    Passport::actingAs($this->owner);
    $this->getJson(route('project.deliverable.index', $this->project->id))
        ->assertJsonPath('data.0.abilities', ['manage' => false, 'statuses' => ['in_progress', 'submitted']]);
    moveDeliverable($this->project, $deliverable->id, 'in_progress')->assertOk();
    moveDeliverable($this->project, $deliverable->id, 'submitted')->assertOk()->assertJsonPath('data.submitted_at', fn ($v) => $v !== null);
    moveDeliverable($this->project, $deliverable->id, 'accepted')->assertForbidden();

    Passport::actingAs($this->user);
    moveDeliverable($this->project, $deliverable->id, 'rejected')->assertJsonValidationErrors('note');
    moveDeliverable($this->project, $deliverable->id, 'rejected', 'Missing the sign-off page')
        ->assertOk()
        ->assertJsonPath('data.decision_note', 'Missing the sign-off page')
        ->assertJsonPath('data.decidedBy.name', $this->user->name);

    Passport::actingAs($this->owner);
    moveDeliverable($this->project, $deliverable->id, 'submitted')->assertOk();

    Passport::actingAs($this->user);
    moveDeliverable($this->project, $deliverable->id, 'accepted')->assertOk()->assertJsonPath('data.status.value', 'accepted');
    moveDeliverable($this->project, $deliverable->id, 'planned')->assertUnprocessable();

    $events = $this->project->activities()->where('event', 'deliverable_status_changed')->pluck('reason')->all();
    expect($events)->toHaveCount(5)->toContain('Missing the sign-off page');
});

test('accepted deliverables are kept and reopening needs a reason', function () {
    $deliverable = ProjectDeliverable::factory()->status('accepted')->create(['project_id' => $this->project->id]);

    $this->deleteJson(route('project.deliverable.destroy', [$this->project->id, $deliverable->id]))->assertUnprocessable();
    moveDeliverable($this->project, $deliverable->id, 'in_progress')->assertJsonValidationErrors('note');
    moveDeliverable($this->project, $deliverable->id, 'in_progress', 'Client found an error')->assertOk();
    $this->deleteJson(route('project.deliverable.destroy', [$this->project->id, $deliverable->id]))->assertOk();
});

test('people outside the deliverable cannot move it and others cannot edit the plan', function () {
    $deliverable = ProjectDeliverable::factory()->create(['project_id' => $this->project->id]);
    Passport::actingAs($this->owner);

    moveDeliverable($this->project, $deliverable->id, 'in_progress')->assertForbidden();
    $this->postJson(route('project.deliverable.store', $this->project->id), ['name' => 'Mine'])->assertForbidden();
});

test('deliverables of other or hidden projects cannot be reached', function () {
    $other = Project::factory()->createdBy(createUser())->create();
    $deliverable = ProjectDeliverable::factory()->create(['project_id' => $other->id]);
    deliverablePermissions($this->user, ['project.access', 'project.edit']);

    $this->getJson(route('project.deliverable.index', $other->id))->assertNotFound();
    moveDeliverable($this->project, $deliverable->id, 'in_progress')->assertNotFound();
});

test('a milestone completes only when its deliverables are accepted', function () {
    ProjectDeliverable::factory()->create(['project_id' => $this->project->id, 'milestone_id' => $this->milestone->id]);

    $this->putJson(route('project.milestone.update', [$this->project->id, $this->milestone->id]), ['is_completed' => true])
        ->assertUnprocessable()
        ->assertJsonPath('message', '1 deliverable is not accepted yet.');
});

test('a late deliverable shows in project health', function () {
    ProjectDeliverable::factory()->create(['project_id' => $this->project->id, 'due_date' => now()->subDay()->toDateString()]);
    ProjectDeliverable::factory()->status('accepted')->create(['project_id' => $this->project->id, 'due_date' => now()->subDay()->toDateString()]);

    $reasons = collect($this->getJson(route('project.show', $this->project->id))->json('data.health.reasons'))->pluck('message', 'code');

    expect($reasons['deliverable_late'])->toBe('1 deliverable past the due date and not accepted');
});
