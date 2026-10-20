<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskSavedView;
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
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->otherUser = createUser();
});

/**
 * Limit the acting user to plain task access, so only involved tasks are visible.
 */
function limitToInvolvedTasks(User $user): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function viewTask(array $attributes = []): Task
{
    return Task::factory()->create(['company_id' => test()->company->id, ...$attributes]);
}

/**
 * Board
 */
test('board returns a column per active status with counts and cards', function () {
    viewTask(['task_status_id' => $this->statuses['todo']]);
    viewTask(['task_status_id' => $this->statuses['todo']]);
    viewTask(['task_status_id' => $this->statuses['in_progress']]);
    viewTask(['task_status_id' => $this->statuses['todo'], 'archived_at' => now()]);

    $response = $this->getJson(route('task.board'))->assertOk();
    $columns = collect($response->json('data.columns'))->keyBy('status.category');

    expect($columns->keys()->all())->toBe(['todo', 'in_progress', 'review', 'done', 'cancelled'])
        ->and($columns['todo']['total'])->toBe(2)
        ->and($columns['todo']['tasks'])->toHaveCount(2)
        ->and($columns['in_progress']['total'])->toBe(1)
        ->and($columns['done']['total'])->toBe(0)
        ->and($columns['todo']['tasks'][0]['abilities']['transition'])->toBeTrue()
        ->and($response->json('data.transitions.'.$this->statuses['todo']))->toContain($this->statuses['in_progress']);
});

test('board pages a single column with an offset', function () {
    foreach (range(1, 3) as $i) {
        viewTask(['task_status_id' => $this->statuses['todo'], 'priority' => $i]);
    }

    $first = $this->getJson(route('task.board', ['per_column' => 2]))->assertOk();
    $todo = collect($first->json('data.columns'))->firstWhere('status.category', 'todo');
    expect($todo['tasks'])->toHaveCount(2)->and($todo['total'])->toBe(3);

    $more = $this->getJson(route('task.board', ['per_column' => 2, 'offset' => 2, 'column_status_id' => $this->statuses['todo']]))->assertOk();

    expect($more->json('data.columns'))->toHaveCount(1)
        ->and($more->json('data.columns.0.tasks'))->toHaveCount(1)
        ->and($more->json('data.columns.0.tasks.0.priority.value'))->toBe(1);
});

test('board applies filters and only shows tasks the user can see', function () {
    limitToInvolvedTasks($this->user);
    $mine = viewTask(['assignee_id' => $this->employee->id, 'priority' => Task::PRIORITY_URGENT]);
    viewTask(['assignee_id' => $this->employee->id, 'priority' => Task::PRIORITY_LOW]);
    Task::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, 'priority' => Task::PRIORITY_URGENT]);

    $response = $this->getJson(route('task.board', ['priority' => Task::PRIORITY_URGENT]))->assertOk();
    $ids = collect($response->json('data.columns'))->flatMap(fn ($column) => collect($column['tasks'])->pluck('id'));

    expect($ids->all())->toBe([$mine->id])
        ->and(collect($response->json('data.columns'))->sum('total'))->toBe(1);
});

test('board shows only the filtered status columns', function () {
    $response = $this->getJson(route('task.board', ['task_status_id' => $this->statuses['review']]))->assertOk();

    expect(collect($response->json('data.columns'))->pluck('status.category')->all())->toBe(['review']);
});

/**
 * Timeline
 */
test('timeline returns tasks whose dates overlap the window', function () {
    $inside = viewTask(['start_date' => '2026-11-03', 'due_date' => '2026-11-05']);
    $spanning = viewTask(['start_date' => '2026-10-20', 'due_date' => '2026-12-20']);
    $dueOnly = viewTask(['start_date' => null, 'due_date' => '2026-11-10']);
    viewTask(['start_date' => '2026-10-01', 'due_date' => '2026-10-15']);
    viewTask(['start_date' => null, 'due_date' => null]);

    $response = $this->getJson(route('task.timeline', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();

    expect(collect($response->json('data.tasks'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$inside->id, $spanning->id, $dueOnly->id])->sort()->values()->all())
        ->and($response->json('data.undated_count'))->toBe(1)
        ->and($response->json('data.truncated'))->toBeFalse()
        ->and($response->json('data.tasks.0.abilities.manage'))->toBeTrue();
});

test('timeline only reports dependencies between visible tasks', function () {
    limitToInvolvedTasks($this->user);
    $window = ['start_date' => '2026-11-03', 'due_date' => '2026-11-05'];
    $first = viewTask($window);
    $second = viewTask($window);
    $hidden = Task::factory()->createdBy($this->otherUser)->create(['company_id' => $this->company->id, ...$window]);
    DB::table('task_dependencies')->insert([
        ['task_id' => $second->id, 'depends_on_id' => $first->id],
        ['task_id' => $second->id, 'depends_on_id' => $hidden->id],
    ]);

    $response = $this->getJson(route('task.timeline', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();

    expect(collect($response->json('data.tasks'))->pluck('id')->all())->not->toContain($hidden->id)
        ->and($response->json('data.dependencies'))->toBe([['task_id' => $second->id, 'depends_on_id' => $first->id]]);
});

test('timeline validates its window', function (array $params, string $field) {
    $this->getJson(route('task.timeline', $params))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing dates' => [[], 'from'],
    'end before start' => [['from' => '2026-11-10', 'to' => '2026-11-01'], 'to'],
    'longer than a year' => [['from' => '2026-01-01', 'to' => '2027-06-01'], 'to'],
]);

/**
 * Grouped list
 */
test('list grouped by status keeps groups together and counts every group', function () {
    $done = viewTask(['task_status_id' => $this->statuses['done']]);
    $todo = viewTask(['task_status_id' => $this->statuses['todo']]);
    $review = viewTask(['task_status_id' => $this->statuses['review']]);
    viewTask(['task_status_id' => $this->statuses['todo']]);

    $response = $this->getJson(route('task.index', ['group_by' => 'status', 'paginate' => 3]))->assertOk();

    expect(collect($response->json('data'))->pluck('status.category')->all())->toBe(['todo', 'todo', 'review'])
        ->and($response->json('groups'))->toBe([
            (string) $this->statuses['todo'] => 2,
            (string) $this->statuses['review'] => 1,
            (string) $this->statuses['done'] => 1,
        ]);
});

test('list grouped by assignee puts unassigned tasks last', function () {
    $bob = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Bob', 'last_name' => 'Zed']);
    $amy = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Amy', 'last_name' => 'Zed']);
    $unassigned = viewTask();
    $forBob = viewTask(['assignee_id' => $bob->id]);
    $forAmy = viewTask(['assignee_id' => $amy->id]);

    $response = $this->getJson(route('task.index', ['group_by' => 'assignee']))->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$forAmy->id, $forBob->id, $unassigned->id])
        ->and($response->json('groups.none'))->toBe(1);
});

test('list grouped by project counts tasks per project', function () {
    $project = Project::factory()->create(['company_id' => $this->company->id]);
    viewTask(['project_id' => $project->id]);
    viewTask();

    $this->getJson(route('task.index', ['group_by' => 'project']))
        ->assertOk()
        ->assertJsonPath('groups.'.$project->id, 1)
        ->assertJsonPath('groups.none', 1);
});

test('an unknown grouping is rejected', function () {
    $this->getJson(route('task.index', ['group_by' => 'company']))->assertUnprocessable();
});

test('ungrouped lists have no group counts', function () {
    $this->getJson(route('task.index'))->assertOk()->assertJsonMissingPath('groups');
});

/**
 * Saved views
 */
test('a user can save, rename and delete their own views', function () {
    $created = $this->postJson(route('task-saved-view.store'), [
        'name' => 'My urgent work',
        'layout' => 'board',
        'group_by' => null,
        'filters' => ['priority' => 4, 'involvement' => 'assigned', 'search_data' => ''],
    ])->assertCreated()->assertJsonPath('data.filters', ['priority' => 4, 'involvement' => 'assigned']);
    $id = $created->json('data.id');

    $this->putJson(route('task-saved-view.update', $id), ['name' => 'Urgent', 'layout' => 'list', 'group_by' => 'status', 'filters' => []])
        ->assertOk()
        ->assertJsonPath('data.name', 'Urgent')
        ->assertJsonPath('data.group_by', 'status');

    $this->getJson(route('task-saved-view.index'))->assertOk()->assertJsonCount(1, 'data');

    $this->deleteJson(route('task-saved-view.destroy', $id))->assertOk();
    expect(TaskSavedView::count())->toBe(0);
});

test('views are private to their owner', function () {
    $theirs = TaskSavedView::factory()->create(['user_id' => $this->otherUser->id]);

    $this->getJson(route('task-saved-view.index'))->assertOk()->assertJsonCount(0, 'data');
    $this->putJson(route('task-saved-view.update', $theirs->id), ['name' => 'Mine now', 'layout' => 'list'])->assertNotFound();
    $this->deleteJson(route('task-saved-view.destroy', $theirs->id))->assertNotFound();
});

test('view names are unique per user only', function () {
    TaskSavedView::factory()->create(['user_id' => $this->otherUser->id, 'name' => 'Overdue']);
    $this->postJson(route('task-saved-view.store'), ['name' => 'Overdue', 'layout' => 'list'])->assertCreated();

    $this->postJson(route('task-saved-view.store'), ['name' => 'Overdue', 'layout' => 'list'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

test('views reject unknown filters and layouts', function () {
    $this->postJson(route('task-saved-view.store'), ['name' => 'Odd', 'layout' => 'gantt', 'filters' => ['tree_roots' => 1]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['layout', 'filters']);
});

test('a user can keep a limited number of views', function () {
    TaskSavedView::factory()->count(TaskSavedView::MAX_PER_USER)->create(['user_id' => $this->user->id]);

    $this->postJson(route('task-saved-view.store'), ['name' => 'One more', 'layout' => 'list'])->assertUnprocessable();
});

test('saved views need task access', function () {
    $this->user->role->permissions()->sync([]);
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->getJson(route('task-saved-view.index'))->assertForbidden();
    $this->getJson(route('task.board'))->assertForbidden();
});
