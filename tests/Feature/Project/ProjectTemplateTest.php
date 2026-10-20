<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Models\Project\ProjectMilestone;
use App\Models\Project\ProjectTemplate;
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
    $this->member = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->source = Project::factory()->create([
        'company_id' => $this->company->id,
        'manager_id' => $this->employee->id,
        'name' => 'Website launch',
        'planned_start_date' => '2026-01-01',
        'planned_end_date' => '2026-03-02',
        'budget_amount' => 5000,
    ]);
    $this->source->members()->attach($this->member->id);
    $this->milestone = ProjectMilestone::factory()->create(['project_id' => $this->source->id, 'name' => 'Design done', 'due_date' => '2026-01-21']);
    ProjectDeliverable::factory()->create(['project_id' => $this->source->id, 'milestone_id' => $this->milestone->id, 'name' => 'Style guide', 'due_date' => '2026-01-20', 'owner_id' => $this->member->id, 'status' => 'accepted']);

    $parent = Task::factory()->create([
        'company_id' => $this->company->id, 'project_id' => $this->source->id, 'milestone_id' => $this->milestone->id,
        'title' => 'Design the home page', 'assignee_id' => $this->member->id, 'priority' => Task::PRIORITY_HIGH,
        'start_date' => '2026-01-05', 'due_date' => '2026-01-15', 'task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE],
    ]);
    $parent->checklistItems()->create(['title' => 'Mobile layout', 'display_order' => 1]);
    Task::factory()->create(['company_id' => $this->company->id, 'project_id' => $this->source->id, 'parent_id' => $parent->id, 'title' => 'Hero image', 'due_date' => '2026-01-10']);
    Task::factory()->create(['company_id' => $this->company->id, 'project_id' => $this->source->id, 'title' => 'Dropped idea', 'task_status_id' => $this->statuses[TaskStatus::CATEGORY_CANCELLED]]);
    Task::factory()->create(['company_id' => $this->company->id, 'project_id' => $this->source->id, 'title' => 'Old note', 'archived_at' => now()]);
});

test('saving a project as a template keeps its plan as day offsets without people or money', function () {
    $response = $this->postJson(route('project.save-as-template', $this->source->id), ['name' => 'Website template', 'company_id' => $this->company->id])
        ->assertCreated()
        ->assertJsonPath('data.counts', ['milestones' => 1, 'deliverables' => 1, 'tasks' => 1, 'subtasks' => 1, 'duration_days' => 60])
        ->assertJsonPath('data.source_project.name', 'Website launch');

    $structure = ProjectTemplate::find($response->json('data.id'))->structure;
    expect($structure['milestones'][0])->toBe(['key' => 'm1', 'name' => 'Design done', 'description' => $this->milestone->description, 'offset_days' => 20])
        ->and($structure['tasks'][0]['start_offset'])->toBe(4)
        ->and($structure['tasks'][0]['checklist'])->toBe(['Mobile layout'])
        ->and($structure['tasks'][0]['subtasks'][0]['due_offset'])->toBe(9)
        ->and(json_encode($structure))->not->toContain((string) $this->member->id.'"')
        ->and(json_encode($structure))->not->toContain('5000');
});

test('a new project from a template gets the plan shifted to its start date', function () {
    $templateId = $this->postJson(route('project.save-as-template', $this->source->id), ['name' => 'Website template', 'company_id' => $this->company->id])->json('data.id');

    $projectId = $this->postJson(route('project.from-template'), [
        'template_id' => $templateId,
        'name' => 'Intranet launch',
        'planned_start_date' => '2026-11-02',
    ])->assertCreated()
        ->assertJsonPath('data.status.value', 'planning')
        ->assertJsonPath('data.planned_end_date', '2027-01-01')
        ->assertJsonPath('data.origin_type', 'template')
        ->json('data.id');

    $project = Project::find($projectId);
    $milestone = $project->milestones()->first();
    $task = Task::where('project_id', $projectId)->whereNull('parent_id')->first();

    expect($milestone->due_date->toDateString())->toBe('2026-11-22')
        ->and($project->deliverables()->first()->status)->toBe('planned')
        ->and($project->deliverables()->first()->owner_id)->toBeNull()
        ->and($task->title)->toBe('Design the home page')
        ->and($task->milestone_id)->toBe($milestone->id)
        ->and($task->assignee_id)->toBeNull()
        ->and($task->status->category)->toBe(TaskStatus::CATEGORY_TODO)
        ->and($task->due_date->toDateString())->toBe('2026-11-16')
        ->and($task->checklistItems()->pluck('title')->all())->toBe(['Mobile layout'])
        ->and(Task::where('parent_id', $task->id)->value('due_date')->toDateString())->toBe('2026-11-11')
        ->and($project->budget_amount)->toBeNull();
});

test('duplicating copies the chosen parts and repeats safely', function () {
    $payload = ['name' => 'Website launch (2027)', 'planned_start_date' => '2027-01-01', 'include_members' => true, 'include_milestones' => true, 'include_tasks' => false, 'request_id' => 'dup-1'];

    $first = $this->postJson(route('project.duplicate', $this->source->id), $payload)->assertCreated()->json('data.id');
    $again = $this->postJson(route('project.duplicate', $this->source->id), $payload)->assertCreated()->json('data.id');

    $copy = Project::find($first);
    expect($again)->toBe($first)
        ->and($copy->members()->pluck('employees.id')->all())->toBe([$this->member->id])
        ->and($copy->milestones()->count())->toBe(1)
        ->and(Task::where('project_id', $copy->id)->count())->toBe(0)
        ->and($copy->origin_type)->toBe('duplicate')
        ->and($this->source->activities()->where('event', 'duplicated')->count())->toBe(1);
});

test('templates follow company scope and cannot be deleted once used', function () {
    $template = ProjectTemplate::factory()->create(['company_id' => $this->company->id]);
    $this->postJson(route('project.from-template'), ['template_id' => $template->id, 'name' => 'From factory'])->assertCreated();

    $this->deleteJson(route('project-template.destroy', $template->id))->assertUnprocessable();
    $this->putJson(route('project-template.update', $template->id), ['is_active' => false])->assertOk();
    $this->postJson(route('project.from-template'), ['template_id' => $template->id, 'name' => 'Again'])->assertUnprocessable();

    $this->getJson(route('project-template.index'))->assertOk()->assertJsonPath('data.0.counts.tasks', 1);
});

test('a template from another company is invisible to scoped users', function () {
    $foreign = ProjectTemplate::factory()->create(['company_id' => Company::factory()->create()->id]);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['project.access', 'project.create', 'project-template.access', 'task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->postJson(route('project.from-template'), ['template_id' => $foreign->id, 'name' => 'Nope'])->assertUnprocessable();
    $this->postJson(route('project.save-as-template', $this->source->id), ['name' => 'X'])->assertForbidden();
});
