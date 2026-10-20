<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectCostEntry;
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
    budgetPermissions($this->user, ['project.access', 'project.edit', 'project-budget.access', 'project-budget.edit']);
    Passport::actingAs($this->user);

    $this->project = Project::factory()->create([
        'company_id' => $this->company->id,
        'manager_id' => $this->employee->id,
        'planned_end_date' => now()->addMonths(3)->toDateString(),
    ]);
});

function budgetPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function recordCost(Project $project, float $amount, string $category = 'software')
{
    return test()->postJson(route('project.cost.store', $project->id), [
        'category' => $category,
        'description' => 'Licence',
        'amount' => $amount,
        'incurred_on' => now()->toDateString(),
    ]);
}

test('a manager sets a budget and records costs; totals add up by category', function () {
    $this->putJson(route('project.budget.update', $this->project->id), ['budget_amount' => 10000, 'currency' => 'usd'])
        ->assertOk()
        ->assertJsonPath('data.amount', 10000)
        ->assertJsonPath('data.currency', 'USD');

    recordCost($this->project, 2500.50)->assertCreated()->assertJsonPath('data.category.label', 'Software & licences');
    recordCost($this->project, 1499.50, 'travel')->assertCreated();

    $this->getJson(route('project.budget.show', $this->project->id))
        ->assertOk()
        ->assertJsonPath('data.spent', 4000)
        ->assertJsonPath('data.remaining', 6000)
        ->assertJsonPath('data.percent_used', 40)
        ->assertJsonPath('data.by_category.0', ['category' => 'software', 'label' => 'Software & licences', 'amount' => 2500.5])
        ->assertJsonCount(2, 'data.entries')
        ->assertJsonPath('data.can_edit', true);

    expect($this->project->activities()->pluck('event')->all())->toContain('budget_changed', 'cost_added');
});

test('costs can be corrected and removed with history', function () {
    $id = recordCost($this->project, 100)->json('data.id');

    $this->putJson(route('project.cost.update', [$this->project->id, $id]), ['amount' => 150])->assertOk()->assertJsonPath('data.amount', 150);
    $this->deleteJson(route('project.cost.destroy', [$this->project->id, $id]))->assertOk();

    $events = $this->project->activities()->pluck('event')->all();
    expect($events)->toContain('cost_updated', 'cost_removed')
        ->and(ProjectCostEntry::count())->toBe(0);
});

test('invalid costs are rejected', function () {
    $this->postJson(route('project.cost.store', $this->project->id), ['category' => 'yachts', 'description' => 'x', 'amount' => -5, 'incurred_on' => now()->addDay()->toDateString()])
        ->assertJsonValidationErrors(['category', 'amount', 'incurred_on']);
});

test('money stays hidden from people without the budget permission', function () {
    $this->project->update(['budget_amount' => 1000]);
    ProjectCostEntry::factory()->create(['project_id' => $this->project->id, 'amount' => 1200]);

    $this->getJson(route('project.show', $this->project->id))->assertJsonPath('data.budget.spent', 1200);

    budgetPermissions($this->user, ['project.access', 'project.edit']);
    $this->getJson(route('project.show', $this->project->id))
        ->assertJsonMissingPath('data.budget')
        // Health still warns, without amounts.
        ->assertJsonPath('data.health.reasons.0.message', 'Spending is more than 10% over the budget');
    $this->getJson(route('project.budget.show', $this->project->id))->assertForbidden();
    recordCost($this->project, 10)->assertForbidden();
});

test('changing money needs both the budget permission and the right to manage the project', function () {
    $other = Project::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $other->members()->attach($this->employee->id);

    $this->getJson(route('project.budget.show', $other->id))->assertOk()->assertJsonPath('data.can_edit', false);
    recordCost($other, 10)->assertForbidden();

    $this->project->update(['archived_at' => now()]);
    recordCost($this->project, 10)->assertUnprocessable();
});

test('costs of another project cannot be reached', function () {
    $other = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $entry = ProjectCostEntry::factory()->create(['project_id' => $other->id]);

    $this->deleteJson(route('project.cost.destroy', [$this->project->id, $entry->id]))->assertNotFound();
});
