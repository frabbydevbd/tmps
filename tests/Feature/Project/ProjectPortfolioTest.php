<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Project\Project;
use App\Models\Project\ProjectCostEntry;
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
    $this->department = Department::factory()->create(['company_id' => $this->company->id]);
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    portfolioPermissions($this->user, ['project.access', 'project-budget.access']);
    Passport::actingAs($this->user);

    $make = fn (string $name, array $attributes = []) => Project::factory()->create([
        'company_id' => $this->company->id,
        'manager_id' => $this->employee->id,
        'department_id' => $this->department->id,
        'name' => $name,
        'planned_start_date' => now()->subDays(5)->toDateString(),
        'planned_end_date' => now()->addMonths(6)->toDateString(),
        ...$attributes,
    ]);
    $this->late = $make('Late rollout', ['planned_end_date' => now()->subDays(2)->toDateString()]);
    $this->risky = $make('Risky migration', ['budget_amount' => 1000, 'currency' => 'USD']);
    ProjectMilestone::factory()->create(['project_id' => $this->risky->id, 'name' => 'Cut-over', 'due_date' => now()->subDay()->toDateString()]);
    ProjectCostEntry::factory()->create(['project_id' => $this->risky->id, 'amount' => 400]);
    $this->healthy = $make('Healthy research', ['budget_amount' => 2000, 'currency' => 'USD']);
    ProjectMilestone::factory()->create(['project_id' => $this->healthy->id, 'name' => 'Findings', 'due_date' => now()->addMonth()->toDateString()]);
    $this->done = $make('Finished pilot', ['status' => Project::STATUS_COMPLETED]);
    Project::factory()->createdBy(createUser())->create(['name' => 'Hidden project']);
});

function portfolioPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

test('the portfolio lists visible projects worst health first with a summary', function () {
    $response = $this->getJson(route('project.portfolio'))->assertOk();

    expect(collect($response->json('data'))->pluck('name')->all())->toBe(['Late rollout', 'Risky migration', 'Healthy research', 'Finished pilot'])
        ->and($response->json('summary.projects'))->toBe(4)
        ->and(collect($response->json('summary.by_health'))->pluck('count', 'value')->all())->toBe(['on_track' => 1, 'at_risk' => 1, 'off_track' => 1])
        ->and($response->json('summary.milestones'))->toBe(['total' => 2, 'overdue' => 1])
        ->and($response->json('summary.budget'))->toBe([['currency' => 'USD', 'amount' => 3000, 'spent' => 400, 'over_budget' => 0]])
        ->and($response->json('truncated'))->toBeFalse();

    $row = collect($response->json('data'))->firstWhere('name', 'Healthy research');
    expect($row['next_milestone']['name'])->toBe('Findings')
        ->and($row['budget']['amount'])->toEqual(2000);
});

test('filters combine: health, status, department and end dates', function () {
    $names = fn (array $query) => collect($this->getJson(route('project.portfolio', $query))->assertOk()->json('data'))->pluck('name')->all();

    expect($names(['health' => ['at_risk', 'off_track']]))->toBe(['Late rollout', 'Risky migration'])
        ->and($names(['health' => ['none']]))->toBe(['Finished pilot'])
        ->and($names(['status' => ['completed']]))->toBe(['Finished pilot'])
        ->and($names(['department_id' => $this->department->id, 'end_to' => now()->toDateString()]))->toBe(['Late rollout'])
        ->and($names(['sort_by' => 'name']))->toBe(['Finished pilot', 'Healthy research', 'Late rollout', 'Risky migration']);

    $this->getJson(route('project.portfolio', ['health' => ['sideways']]))->assertJsonValidationErrors('health.0');
});

test('the portfolio paginates after filtering and hides money without permission', function () {
    $this->getJson(route('project.portfolio', ['paginate' => 2, 'page' => 2]))
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('data.0.name', 'Healthy research');

    portfolioPermissions($this->user, ['project.access']);
    $this->getJson(route('project.portfolio'))
        ->assertJsonPath('summary.budget', null)
        ->assertJsonMissingPath('data.0.budget');
});

test('the portfolio limit is reported', function () {
    config(['projects.portfolio_limit' => 2]);

    $this->getJson(route('project.portfolio'))->assertJsonPath('truncated', true)->assertJsonPath('summary.projects', 2);
});
