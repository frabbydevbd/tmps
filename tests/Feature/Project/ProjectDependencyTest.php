<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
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
    dependencyPermissions($this->user);
    Passport::actingAs($this->user);

    $managed = fn (array $attributes = []) => Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id, ...$attributes]);
    $this->mobile = $managed(['name' => 'Mobile app']);
    $this->api = $managed(['name' => 'Public API']);
    $this->auth = $managed(['name' => 'Single sign-on']);
});

function dependencyPermissions(User $user): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', ['project.access', 'project.edit'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function linkProjects(Project $project, Project $dependsOn, ?string $note = null)
{
    return test()->postJson(route('project.dependency.store', $project->id), array_filter(['depends_on_id' => $dependsOn->id, 'note' => $note]));
}

test('a project waits on others and both sides show the link', function () {
    linkProjects($this->mobile, $this->api, 'Needs the v2 endpoints')
        ->assertCreated()
        ->assertJsonPath('data.depends_on.0.code', $this->api->code)
        ->assertJsonPath('data.depends_on.0.note', 'Needs the v2 endpoints')
        ->assertJsonPath('data.can_edit', true);

    $this->getJson(route('project.dependency.index', $this->api->id))
        ->assertJsonPath('data.blocking.0.name', 'Mobile app')
        ->assertJsonCount(0, 'data.depends_on');

    expect($this->mobile->activities()->where('event', 'dependency_added')->first()->reason)->toBe('Needs the v2 endpoints');
});

test('self links, duplicates and cycles are refused', function () {
    linkProjects($this->mobile, $this->mobile)->assertUnprocessable();
    linkProjects($this->mobile, $this->api)->assertCreated();
    linkProjects($this->mobile, $this->api)->assertUnprocessable();
    linkProjects($this->api, $this->auth)->assertCreated();

    linkProjects($this->auth, $this->mobile)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This dependency would create a circular chain of projects.');
});

test('a hidden project is listed without its details and cannot be linked', function () {
    $hidden = Project::factory()->createdBy(createUser())->create(['name' => 'Secret merger']);
    DB::table('project_dependencies')->insert(['project_id' => $this->mobile->id, 'depends_on_id' => $hidden->id, 'note' => 'confidential']);

    $this->getJson(route('project.dependency.index', $this->mobile->id))
        ->assertJsonPath('data.depends_on.0', ['project_id' => null, 'is_visible' => false, 'note' => null]);

    linkProjects($this->api, $hidden)->assertUnprocessable();
});

test('only managers of the waiting project change its links', function () {
    $other = Project::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $other->members()->attach($this->employee->id);

    linkProjects($other, $this->api)->assertForbidden();
    linkProjects($this->mobile, $other)->assertCreated();
    $this->deleteJson(route('project.dependency.destroy', [$this->mobile->id, $other->id]))->assertOk();
    $this->deleteJson(route('project.dependency.destroy', [$this->mobile->id, $other->id]))->assertNotFound();
});

test('a late upstream project puts the waiting project at risk without naming it', function () {
    $late = Project::factory()->createdBy(createUser())->create(['planned_end_date' => now()->subDays(3)->toDateString()]);
    DB::table('project_dependencies')->insert(['project_id' => $this->mobile->id, 'depends_on_id' => $late->id]);
    $this->mobile->update(['planned_end_date' => now()->addMonths(4)->toDateString()]);

    $reasons = collect($this->getJson(route('project.show', $this->mobile->id))->json('data.health.reasons'))->pluck('message', 'code');

    expect($reasons['upstream_late'])->toBe('Waiting on 1 project that is unfinished and past the planned end')
        ->and($reasons['upstream_late'])->not->toContain($late->code);
});
