<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Task\Task;
use App\Models\Task\TaskOrgUnit;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);

    $this->acme = Company::factory()->create(['name' => 'Acme']);
    $this->globex = Company::factory()->create(['name' => 'Globex']);
    $this->engineering = Department::factory()->create(['company_id' => $this->acme->id, 'name' => 'Engineering']);
    $this->marketing = Department::factory()->create(['company_id' => $this->acme->id, 'name' => 'Marketing']);
    $this->platform = Team::factory()->create(['company_id' => $this->acme->id, 'department_id' => $this->engineering->id]);
    $this->sales = Department::factory()->create(['company_id' => $this->globex->id, 'name' => 'Sales']);

    $this->me = Employee::factory()->create(['company_id' => $this->acme->id, 'department_id' => $this->engineering->id, 'team_id' => $this->platform->id]);
    $this->designer = Employee::factory()->create(['company_id' => $this->acme->id, 'department_id' => $this->marketing->id]);
    $this->seller = Employee::factory()->create(['company_id' => $this->globex->id, 'department_id' => $this->sales->id]);

    $this->user = createUser(['employee_id' => $this->me->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
});

/**
 * @return array<int, array<string, mixed>>
 */
function unitsOf(int $taskId): array
{
    return TaskOrgUnit::where('task_id', $taskId)->orderBy('id')
        ->get(['source', 'employee_id', 'company_id', 'department_id'])
        ->map(fn ($unit) => $unit->only(['source', 'employee_id', 'company_id', 'department_id']))
        ->all();
}

function loginAs(array $slugs, array $attributes = [], array $companyIds = []): User
{
    $user = createUser($attributes);
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
    foreach ($companyIds as $companyId) {
        DB::table('user_company_scopes')->insert(['user_id' => $user->id, 'company_id' => $companyId]);
    }
    Passport::actingAs($user);

    return $user;
}

test('a title is enough: the task belongs to the creator unit', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Fix login bug'])
        ->assertCreated()
        ->assertJsonPath('data.company_id', $this->acme->id)
        ->assertJsonPath('data.priority.label', 'Medium')
        ->assertJsonPath('data.org_units.0.source', 'creator')
        ->assertJsonPath('data.org_units.0.department.name', 'Engineering')
        ->json('data.id');

    expect(Task::find($id)->department_id)->toBe($this->engineering->id);
});

test('the assignee decides the organization when there is one', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Prepare launch post', 'assignee_id' => $this->designer->id])
        ->assertCreated()
        ->json('data.id');

    expect(unitsOf($id))->toBe([
        ['source' => 'assignee', 'employee_id' => $this->designer->id, 'company_id' => $this->acme->id, 'department_id' => $this->marketing->id],
    ]);
});

test('people from several departments and companies give the task several units', function () {
    $id = $this->postJson(route('task.store'), [
        'title' => 'Joint campaign',
        'assignee_id' => $this->designer->id,
        'member_ids' => [$this->seller->id, $this->me->id],
    ])->assertCreated()->json('data.id');

    expect(collect(unitsOf($id))->pluck('department_id')->sort()->values()->all())
        ->toBe(collect([$this->engineering->id, $this->marketing->id, $this->sales->id])->sort()->values()->all());

    $this->getJson(route('task.index', ['department_id' => $this->sales->id]))->assertJsonPath('data.0.id', $id);
    $this->getJson(route('task.index', ['company_id' => $this->globex->id]))->assertJsonPath('data.0.id', $id);
});

test('a user without an employee record must choose a company', function () {
    loginAs(['task.access', 'task.create', 'all.company.access', 'all.branch.access']);

    $this->postJson(route('task.store'), ['title' => 'Admin task'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.company_id.0', 'Choose a company for this task.');

    $id = $this->postJson(route('task.store'), ['title' => 'Admin task', 'company_id' => $this->globex->id])
        ->assertCreated()->json('data.id');
    expect(unitsOf($id))->toBe([['source' => 'manual', 'employee_id' => null, 'company_id' => $this->globex->id, 'department_id' => null]]);
});

test('units are snapshots and follow assignment changes', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Snapshot', 'assignee_id' => $this->designer->id])->json('data.id');

    $this->designer->update(['department_id' => $this->engineering->id]);
    expect(unitsOf($id)[0]['department_id'])->toBe($this->marketing->id);

    $this->patchJson(route('task.update', $id), ['assignee_id' => $this->seller->id, 'lock_version' => 0])->assertOk();
    expect(unitsOf($id))->toBe([['source' => 'assignee', 'employee_id' => $this->seller->id, 'company_id' => $this->globex->id, 'department_id' => $this->sales->id]]);

    $this->patchJson(route('task.update', $id), ['assignee_id' => null, 'lock_version' => 1])->assertOk();
    expect(unitsOf($id))->toBe([['source' => 'creator', 'employee_id' => $this->me->id, 'company_id' => $this->acme->id, 'department_id' => $this->engineering->id]]);
});

test('supervisors of any of the task departments can see and manage it', function () {
    $id = $this->postJson(route('task.store'), [
        'title' => 'Cross-team work',
        'assignee_id' => $this->designer->id,
        'member_ids' => [$this->seller->id],
    ])->json('data.id');

    $salesHead = Employee::factory()->create(['company_id' => $this->globex->id]);
    DB::table('department_superiors')->insert(['department_id' => $this->sales->id, 'employee_id' => $salesHead->id, 'type' => 1, 'is_active' => true]);
    loginAs(['task.access', 'task.edit'], ['employee_id' => $salesHead->id]);

    $this->getJson(route('task.show', $id))->assertOk()->assertJsonPath('data.abilities.manage', true);
});

test('people on a task see it even outside their company scope', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Help from Globex', 'member_ids' => [$this->seller->id]])->json('data.id');

    loginAs(['task.access'], ['employee_id' => $this->seller->id]);
    $this->getJson(route('task.show', $id))->assertOk();
});

test('all task access covers tasks with any unit in the user scope', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Shared', 'assignee_id' => $this->designer->id, 'member_ids' => [$this->seller->id]])->json('data.id');
    $acmeOnly = $this->postJson(route('task.store'), ['title' => 'Acme only', 'assignee_id' => $this->designer->id])->json('data.id');

    loginAs(['task.access', 'all.task.access', 'all.branch.access'], [], [$this->globex->id]);

    $ids = collect($this->getJson(route('task.index'))->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toContain($id)->not->toContain($acmeOnly);
});

test('inline edits change one field and keep the lock', function () {
    $id = $this->postJson(route('task.store'), ['title' => 'Inline', 'start_date' => '2026-11-10'])->json('data.id');

    $this->patchJson(route('task.update', $id), ['priority' => Task::PRIORITY_URGENT, 'lock_version' => 0])
        ->assertOk()
        ->assertJsonPath('data.priority.label', 'Urgent')
        ->assertJsonPath('data.title', 'Inline')
        ->assertJsonPath('data.lock_version', 1);

    $this->patchJson(route('task.update', $id), ['due_date' => '2026-11-01', 'lock_version' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('due_date');
    $this->patchJson(route('task.update', $id), ['title' => 'Stale', 'lock_version' => 0])->assertConflict();
});

test('the assignee can add subtasks without the general create permission', function () {
    $parentId = $this->postJson(route('task.store'), ['title' => 'Parent', 'assignee_id' => $this->designer->id])->json('data.id');
    // The designer may assign the Globex seller because their scope covers Globex.
    $designerUser = loginAs(['task.access', 'task.edit', 'all.branch.access'], ['employee_id' => $this->designer->id], [$this->acme->id, $this->globex->id]);

    $this->postJson(route('task.store'), ['title' => 'Not allowed here', 'parent_id' => $parentId])->assertForbidden();

    $child = $this->postJson(route('task.subtask.store', $parentId), ['title' => 'Draft visuals', 'assignee_id' => $this->seller->id])
        ->assertCreated()
        ->assertJsonPath('data.parent.id', $parentId)
        ->assertJsonPath('data.company_id', $this->acme->id)
        ->json('data');

    expect(unitsOf($child['id'])[0]['company_id'])->toBe($this->globex->id)
        ->and(Task::find($child['id'])->created_by)->toBe($designerUser->id);
});

test('followers cannot add subtasks', function () {
    $parentId = $this->postJson(route('task.store'), ['title' => 'Parent', 'follower_ids' => [$this->designer->id]])->json('data.id');
    loginAs(['task.access', 'task.create', 'task.edit'], ['employee_id' => $this->designer->id]);

    $this->postJson(route('task.subtask.store', $parentId), ['title' => 'Sneaky'])->assertForbidden();
});

test('the create context tells the form where unassigned tasks go', function () {
    $this->getJson(route('task.create-context'))
        ->assertOk()
        ->assertJsonPath('data.needs_company', false)
        ->assertJsonPath('data.employee.department.name', 'Engineering');

    loginAs(['task.access']);
    $this->getJson(route('task.create-context'))->assertOk()->assertJsonPath('data.needs_company', true);
});

test('assignable employees span every company in the user scope', function () {
    $names = collect($this->getJson(route('task.assignable-employees'))->assertOk()->json('data'))->pluck('company.name');

    expect($names->unique()->sort()->values()->all())->toBe(['Acme', 'Globex']);
});

test('existing tasks are backfilled with their own organization', function () {
    $branch = Branch::factory()->create(['company_id' => $this->acme->id]);
    $task = Task::factory()->create(['company_id' => $this->acme->id, 'branch_id' => $branch->id, 'department_id' => $this->marketing->id]);

    expect(unitsOf($task->id))->toBe([['source' => 'manual', 'employee_id' => null, 'company_id' => $this->acme->id, 'department_id' => $this->marketing->id]]);
});

test('a user without an employee record but with one company never has to choose', function () {
    loginAs(['task.access', 'task.create', 'all.branch.access'], [], [$this->globex->id]);

    $this->getJson(route('task.create-context'))
        ->assertOk()
        ->assertJsonPath('data.needs_company', false)
        ->assertJsonPath('data.default_company.name', 'Globex');

    $this->postJson(route('task.store'), ['title' => 'Admin task'])
        ->assertCreated()
        ->assertJsonPath('data.company_id', $this->globex->id);
});
