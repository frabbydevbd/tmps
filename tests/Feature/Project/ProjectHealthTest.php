<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Services\Project\ProjectHealthService;
use Carbon\CarbonImmutable;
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
    $this->health = app(ProjectHealthService::class);
    $this->today = CarbonImmutable::parse('2026-10-20');
});

function healthOf(array $project, array $tasks = [], array $milestones = [], array $facts = []): ?array
{
    $model = (new Project)->forceFill(['status' => Project::STATUS_ACTIVE, ...$project]);

    return test()->health->evaluate(
        $model,
        ['percent' => null, 'overdue' => 0, 'overdue_urgent' => 0, 'blocked' => 0, ...$tasks],
        ['overdue' => 0, 'oldest_overdue_date' => null, ...$milestones],
        $facts,
        test()->today,
    );
}

function reasonCodes(?array $health): array
{
    return array_column($health['reasons'] ?? [], 'code');
}

test('a project with nothing wrong is on track with an explanation', function () {
    $health = healthOf(['planned_start_date' => '2026-10-01', 'planned_end_date' => '2026-12-31'], ['percent' => 30]);

    expect($health['level'])->toBe('on_track')
        ->and($health['version'])->toBe(1)
        ->and(reasonCodes($health))->toBe(['on_track']);
});

test('closed and archived projects have no health', function () {
    expect(healthOf(['status' => Project::STATUS_COMPLETED]))->toBeNull()
        ->and(healthOf(['archived_at' => now()]))->toBeNull();
});

test('passing the planned end is off track', function () {
    $health = healthOf(['planned_end_date' => '2026-10-10'], ['percent' => 90]);

    expect($health['level'])->toBe('off_track')->and(reasonCodes($health))->toContain('past_planned_end');
});

test('overdue, urgent and blocked work make a project at risk and each is listed', function () {
    $health = healthOf(['planned_end_date' => '2027-03-01'], ['percent' => 50, 'overdue' => 3, 'overdue_urgent' => 1, 'blocked' => 2]);

    expect($health['level'])->toBe('at_risk')
        ->and(collect($health['reasons'])->pluck('message', 'code')->all())->toBe([
            'overdue_urgent' => '1 urgent task overdue',
            'overdue_tasks' => '2 other overdue tasks',
            'blocked_tasks' => '2 blocked tasks',
        ]);
});

test('late milestones are at risk, and off track after a week', function () {
    $risk = healthOf(['planned_end_date' => '2027-03-01'], ['percent' => 50], ['overdue' => 1, 'oldest_overdue_date' => '2026-10-17']);
    $off = healthOf(['planned_end_date' => '2027-03-01'], ['percent' => 50], ['overdue' => 2, 'oldest_overdue_date' => '2026-10-10']);

    expect($risk['level'])->toBe('at_risk')
        ->and($risk['reasons'][0]['message'])->toBe('1 milestone past the target date (up to 3 days late)')
        ->and($off['level'])->toBe('off_track');
});

test('using much more time than work done is behind schedule', function () {
    // Half of the planned time used, 10% of the work done.
    $health = healthOf(['planned_start_date' => '2026-09-20', 'planned_end_date' => '2026-11-19'], ['percent' => 10]);

    expect(reasonCodes($health))->toBe(['behind_schedule'])
        ->and($health['reasons'][0]['message'])->toBe('50% of the planned time used but 10% of the work done');
});

test('ending soon with little done is at risk', function () {
    $health = healthOf(['planned_end_date' => '2026-10-27'], ['percent' => 40]);

    expect(reasonCodes($health))->toBe(['ending_soon'])
        ->and($health['reasons'][0]['message'])->toBe('Ends in 7 days with 40% done');
});

test('budget and upstream facts are rules too', function () {
    $atBudget = healthOf(['planned_end_date' => '2027-03-01', 'budget_amount' => 1000], ['percent' => 50], [], ['spent' => 1000]);
    $wayOver = healthOf(['planned_end_date' => '2027-03-01', 'budget_amount' => 1000], ['percent' => 50], [], ['spent' => 1200]);
    $waiting = healthOf(['planned_end_date' => '2027-03-01'], ['percent' => 50], [], ['late_upstream' => ['PRJ-00009']]);

    expect($atBudget['level'])->toBe('at_risk')
        ->and($wayOver['level'])->toBe('off_track')
        ->and($wayOver['reasons'][0]['message'])->toBe('Spending is more than 10% over the budget')
        ->and($waiting['reasons'][0]['message'])->toBe('Depends on PRJ-00009, which is unfinished and past its planned end');
});

test('thresholds come from configuration', function () {
    config(['projects.health.ending_soon_days' => 3]);

    expect(healthOf(['planned_end_date' => '2026-10-27'], ['percent' => 40])['level'])->toBe('on_track');
});

test('project responses carry health computed from the project records', function () {
    $project = Project::factory()->create([
        'company_id' => $this->company->id,
        'manager_id' => $this->employee->id,
        'planned_start_date' => now()->subDays(10)->toDateString(),
        'planned_end_date' => now()->addDays(60)->toDateString(),
    ]);
    Task::factory()->create([
        'company_id' => $this->company->id,
        'project_id' => $project->id,
        'task_status_id' => $this->statuses[TaskStatus::CATEGORY_TODO],
        'priority' => Task::PRIORITY_URGENT,
        'due_date' => now()->subDay()->toDateString(),
    ]);
    ProjectMilestone::factory()->create(['project_id' => $project->id, 'due_date' => now()->subDays(2)->toDateString()]);

    $this->getJson(route('project.show', $project->id))
        ->assertOk()
        ->assertJsonPath('data.health.level', 'at_risk')
        ->assertJsonPath('data.health.reasons.0.code', 'milestone_late')
        ->assertJsonPath('data.health.reasons.1.code', 'overdue_urgent');

    $this->getJson(route('project.index'))->assertJsonPath('data.0.health.label', 'At risk');
});
