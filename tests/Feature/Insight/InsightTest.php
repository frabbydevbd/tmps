<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Insight\RiskAcknowledgement;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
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
    // Wednesday 21 Oct 2026; weeks start on Saturday and Friday is the day off.
    $this->travelTo('2026-10-21 09:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);
    $this->team = Team::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'team_id' => $this->team->id, 'first_name' => 'Rahim', 'last_name' => 'Uddin']);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    insightPermissions($this->user, Permission::pluck('slug')->all());
    Passport::actingAs($this->user);

    $this->karim = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'team_id' => $this->team->id, 'first_name' => 'Karim', 'last_name' => 'Hasan']);
    $this->status = fn (string $category) => TaskStatus::where('category', $category)->value('id');
});

function insightPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function insightTask(array $attributes = []): Task
{
    return Task::factory()->create(['company_id' => test()->company->id, 'priority' => Task::PRIORITY_MEDIUM, 'estimate_minutes' => null, 'start_date' => null, 'due_date' => null, ...$attributes]);
}

/*
 * Natural-language search
 */

test('English, Bangla and Banglish requests become task filters', function (string $query, array $filters, ?string $keyword) {
    $response = $this->getJson(route('task.interpret', ['q' => $query]))->assertOk();

    foreach ($filters as $key => $value) {
        expect($response->json("data.filters.{$key}"))->toBe($value);
    }
    expect($response->json('data.keyword'))->toBe($keyword);
})->with([
    'english' => ['show my overdue urgent tasks', ['involvement' => 'assigned', 'overdue' => 1, 'priority' => [4]], null],
    'bangla' => ['আজকের জরুরি কাজ', ['due_from' => '2026-10-21', 'due_to' => '2026-10-21', 'priority' => [4]], null],
    'banglish' => ['karim er kaj ei week', ['due_from' => '2026-10-17', 'due_to' => '2026-10-23'], null],
    'keyword left over' => ['login bug blocked', ['blocked' => 1], 'login bug'],
    'status and priority' => ['high priority in progress', ['priority' => [3, 4], 'category' => ['in_progress']], null],
    'unknown name stays text' => ['assigned to zorro', [], 'assigned to zorro'],
]);

test('names and projects are matched to real records', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'code' => 'PRJ-00042', 'name' => 'Customer portal', 'manager_id' => $this->employee->id]);

    $this->getJson(route('task.interpret', ['q' => 'assigned to karim in project portal']))
        ->assertJsonPath('data.filters.assignee_id', [$this->karim->id])
        ->assertJsonPath('data.filters.project_id', $project->id)
        ->assertJsonPath('data.understood.0.label', 'Assigned to Karim Hasan');
    $this->getJson(route('task.interpret', ['q' => '']))->assertJsonValidationErrors('q');
});

/*
 * Smart scheduling
 */

test('scheduling fills free time after the task it waits on, skipping days off', function () {
    // Thursday is full; Friday is the day off.
    insightTask(['assignee_id' => $this->karim->id, 'estimate_minutes' => 480, 'start_date' => '2026-10-22', 'due_date' => '2026-10-22']);
    $task = insightTask(['assignee_id' => $this->karim->id, 'estimate_minutes' => 600, 'due_date' => '2026-10-24']);

    $this->getJson(route('task.schedule-suggestion', $task->id))
        ->assertOk()
        ->assertJsonPath('data.feasible', true)
        ->assertJsonPath('data.start_date', '2026-10-21')
        ->assertJsonPath('data.due_date', '2026-10-24')
        ->assertJsonPath('data.days.0.minutes', 480)
        ->assertJsonPath('data.later_than_due', false);

    $blocker = insightTask(['code' => 'TSK-BLOCK', 'due_date' => '2026-10-24']);
    $task->blockedBy()->attach($blocker->id, ['created_by' => $this->user->id]);
    $response = $this->getJson(route('task.schedule-suggestion', $task->id))
        ->assertJsonPath('data.start_date', '2026-10-25')
        ->assertJsonPath('data.due_date', '2026-10-26')
        ->assertJsonPath('data.later_than_due', true);
    expect(collect($response->json('data.reasons'))->implode(' '))->toContain('Waits for TSK-BLOCK')->toContain('after the current due date');
});

test('scheduling needs an estimate and someone whose workload the user can see', function () {
    $task = insightTask(['assignee_id' => $this->karim->id]);
    $this->getJson(route('task.schedule-suggestion', $task->id))->assertJsonValidationErrors('estimate_minutes');

    $task->update(['estimate_minutes' => 60]);
    $stranger = Employee::factory()->create();
    insightPermissions($this->user, ['task.access', 'all.task.access', 'all.company.access', 'all.branch.access']);
    $this->getJson(route('task.schedule-suggestion', [$task->id, 'assignee_id' => $stranger->id]))->assertOk();
    insightPermissions($this->user, ['task.access']);
    $own = insightTask(['assignee_id' => $this->employee->id, 'estimate_minutes' => 60]);
    $this->getJson(route('task.schedule-suggestion', [$own->id, 'assignee_id' => $stranger->id]))->assertForbidden();
});

/*
 * Risks
 */

test('risks are found by rule with their reasons', function () {
    insightTask(['code' => 'TSK-LATE', 'priority' => Task::PRIORITY_URGENT, 'due_date' => '2026-10-18', 'assignee_id' => $this->karim->id]);
    $waiting = insightTask(['code' => 'TSK-WAIT']);
    $blocker = insightTask(['code' => 'TSK-BLOCKER']);
    $waiting->blockedBy()->attach($blocker->id, ['created_by' => $this->user->id]);
    DB::table('task_dependencies')->update(['created_at' => '2026-10-15 09:00:00']);
    $idle = insightTask(['code' => 'TSK-IDLE', 'task_status_id' => ($this->status)('in_progress')]);
    DB::table('tasks')->where('id', $idle->id)->update(['updated_at' => '2026-10-10 09:00:00']);
    $project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    ProjectMilestone::factory()->create(['project_id' => $project->id, 'name' => 'Beta', 'due_date' => '2026-10-19']);
    insightTask(['assignee_id' => $this->karim->id, 'estimate_minutes' => 3600, 'start_date' => '2026-10-17', 'due_date' => '2026-10-23']);

    $response = $this->getJson(route('insight.risks'))->assertOk();
    $rules = collect($response->json('data.risks'))->pluck('rule')->countBy();

    expect($rules->all())->toMatchArray(['overdue_priority' => 1, 'blocked_long' => 1, 'inactive' => 1, 'milestone_slipping' => 1, 'over_capacity' => 1])
        ->and(collect($response->json('data.risks'))->firstWhere('rule', 'overdue_priority')['reason'])->toContain('Urgent priority and 3 days overdue')
        ->and(collect($response->json('data.risks'))->firstWhere('rule', 'blocked_long')['reason'])->toContain('Waiting 6 days on TSK-BLOCKER')
        ->and($response->json('data.rules_version'))->toBe(1);
});

test('risks are acknowledged or dismissed with history, and come back when the situation changes', function () {
    $task = insightTask(['code' => 'TSK-LATE', 'priority' => Task::PRIORITY_HIGH, 'due_date' => '2026-10-18']);
    $key = collect($this->getJson(route('insight.risks'))->json('data.risks'))->firstWhere('rule', 'overdue_priority')['key'];

    $this->postJson(route('insight.risks.respond'), ['key' => $key, 'action' => 'acknowledged', 'note' => 'Client knows'])->assertOk();
    $this->getJson(route('insight.risks'))->assertJsonPath('data.risks.0.state', 'acknowledged')->assertJsonPath('data.risks.0.response.note', 'Client knows');

    $this->postJson(route('insight.risks.respond'), ['key' => $key, 'action' => 'dismissed', 'until' => '2026-10-23'])->assertOk();
    $this->getJson(route('insight.risks'))->assertJsonCount(0, 'data.risks');
    $this->getJson(route('insight.risks', ['state' => 'dismissed']))->assertJsonCount(1, 'data.risks');
    $this->getJson(route('insight.risks.history', ['key' => $key]))->assertJsonCount(2, 'data.history');

    // The dismissal ends, and a new due date is a new situation.
    $this->travelTo('2026-10-24 09:00:00');
    $this->getJson(route('insight.risks'))->assertJsonPath('data.risks.0.state', 'open');
    $this->postJson(route('insight.risks.respond'), ['key' => collect($this->getJson(route('insight.risks'))->json('data.risks'))->first()['key'], 'action' => 'dismissed'])->assertOk();
    $task->update(['due_date' => '2026-10-22']);
    $this->getJson(route('insight.risks'))->assertJsonPath('data.risks.0.state', 'open');
});

test('only people who manage the subject respond to a risk', function () {
    $other = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    Passport::actingAs($other);
    $task = Task::factory()->createdBy($other)->create(['company_id' => $this->company->id, 'priority' => Task::PRIORITY_URGENT, 'due_date' => '2026-10-18']);
    Passport::actingAs($this->user);
    insightPermissions($this->user, ['task.access', 'all.task.access', 'all.company.access', 'all.branch.access']);
    $risk = collect($this->getJson(route('insight.risks'))->json('data.risks'))->firstWhere('subject.id', $task->id);
    expect($risk['can_manage'])->toBeTrue();

    insightPermissions($other, ['task.access']);
    Passport::actingAs($other);
    $this->postJson(route('insight.risks.respond'), ['key' => $risk['key'], 'action' => 'dismissed'])->assertOk();
    expect(RiskAcknowledgement::count())->toBe(1);

    $stranger = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    insightPermissions($stranger, ['task.access']);
    Passport::actingAs($stranger);
    $this->postJson(route('insight.risks.respond'), ['key' => $risk['key'], 'action' => 'acknowledged'])->assertNotFound();
});

/*
 * Project summary
 */

test('the project summary is built from the project data and marked as generated', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, 'planned_end_date' => '2026-11-30']);
    $done = ($this->status)('done');
    foreach (range(1, 3) as $i) {
        insightTask(['project_id' => $project->id, 'assignee_id' => $this->karim->id, 'task_status_id' => $done, 'completed_at' => '2026-10-20 10:00:00']);
    }
    $open = insightTask(['project_id' => $project->id, 'assignee_id' => $this->karim->id, 'due_date' => '2026-10-19', 'code' => 'TSK-OPEN']);
    $open->blockedBy()->attach(insightTask(['project_id' => $project->id, 'code' => 'TSK-FIRST'])->id, ['created_by' => $this->user->id]);
    ProjectMilestone::factory()->create(['project_id' => $project->id, 'name' => 'Beta', 'due_date' => '2026-10-28']);

    $response = $this->getJson(route('project.summary', $project->id))->assertOk();

    expect($response->json('data.headline'))->toContain('3 of 5 tasks done (60%)')->toContain('1 overdue')
        ->and(collect($response->json('data.sections'))->pluck('title')->all())->toContain('Progress', 'Milestones', 'Blockers', 'Who is on it')
        ->and($response->json('data.text'))->toContain('TSK-OPEN waits on TSK-FIRST')->toContain('Next: Beta')
        ->and($response->json('data.rules_version'))->toBe(1);
});

/*
 * Workload recommendations
 */

test('overloaded people get a not-started task moved to a free teammate, or to next week', function () {
    $todo = ($this->status)('todo');
    foreach (['2026-10-20', '2026-10-22'] as $index => $due) {
        insightTask(['code' => "TSK-HEAVY{$index}", 'assignee_id' => $this->karim->id, 'task_status_id' => $todo, 'estimate_minutes' => 1500, 'start_date' => '2026-10-17', 'due_date' => $due]);
    }

    $response = $this->getJson(route('workload.recommendations'))->assertOk();
    $first = $response->json('data.suggestions.0');

    expect($response->json('data.overloaded'))->toBe(1)
        ->and($first['type'])->toBe('reassign')
        ->and($first['task']['code'])->toBe('TSK-HEAVY1')
        ->and($first['from']['name'])->toBe('Karim Hasan')
        ->and($first['to']['name'])->toBe('Rahim Uddin')
        ->and(implode(' ', $first['reasons']))->toContain('same team');

    insightTask(['assignee_id' => $this->employee->id, 'estimate_minutes' => 2880, 'start_date' => '2026-10-17', 'due_date' => '2026-10-23']);
    $this->getJson(route('workload.recommendations'))->assertJsonPath('data.suggestions.0.type', 'reschedule')
        ->assertJsonPath('data.suggestions.0.new_due_date', '2026-10-30');
});
