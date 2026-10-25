<?php

use App\Models\Task\Task;
use App\Models\Task\TaskSavedView;
use App\Models\Task\TaskTemplate;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\TaskDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    $this->admin = createUser(['role_id' => 1]);
});

test('demo data builds tasks in every lifecycle state with history', function () {
    $this->seed(DemoDataSeeder::class);

    $tasks = Task::withoutGlobalScopes()->with('status')->get();
    // 29 from TaskDemoSeeder plus 11 from MyWorkDemoSeeder.
    // 40 from the task demo, one converted from a meeting action item and
    // one assigned in the collaboration demo, plus 2 not-started tasks from InsightDemoSeeder.
    expect($tasks)->toHaveCount(44)
        ->and($tasks->pluck('status.category')->unique()->sort()->values()->all())
        ->toBe(['cancelled', 'done', 'in_progress', 'review', 'todo'])
        ->and($tasks->whereNotNull('archived_at'))->toHaveCount(1)
        ->and($tasks->whereNotNull('parent_id'))->toHaveCount(8);

    $flaky = $tasks->firstWhere('title', 'Fix flaky login test on CI');
    expect($flaky->activities()->pluck('event')->all())->toContain('completed', 'reopened');
});

test('demo data includes checklists, tags and dependencies', function () {
    $this->seed(DemoDataSeeder::class);

    $uat = Task::withoutGlobalScopes()->where('title', 'Customer UAT sign-off')->first();
    expect($uat->checklistItems()->count())->toBe(3)
        ->and($uat->tags()->pluck('name')->all())->toBe(['customer-portal', 'release'])
        ->and($uat->blockedBy()->withoutGlobalScopes()->count())->toBe(2)
        ->and(DB::table('task_dependencies')->count())->toBe(5)
        ->and(DB::table('task_checklist_items')->count())->toBe(30);
});

test('demo data includes a weekly and a completion-based recurring series', function () {
    $this->seed(DemoDataSeeder::class);

    $weekly = Task::withoutGlobalScopes()->where('title', 'Publish weekly engineering status report')->orderBy('occurrence_date')->get();
    $rotation = Task::withoutGlobalScopes()->where('title', 'Rotate the on-call schedule')->sole();

    expect($weekly)->toHaveCount(4)
        ->and($weekly->pluck('recurrence_id')->unique())->toHaveCount(1)
        ->and($weekly->take(3)->every(fn (Task $task) => $task->completed_at !== null))->toBeTrue()
        ->and($rotation->recurrence->generate_when)->toBe('completion');
});

test('demo data includes templates, a task from a template and a duplicate', function () {
    $this->seed(DemoDataSeeder::class);

    $fromTemplate = Task::withoutGlobalScopes()->where('title', 'Onboard Nadia Rahman (support engineer)')->first();
    $copy = Task::withoutGlobalScopes()->where('title', 'Fix flaky checkout test on CI')->first();

    expect(TaskTemplate::withoutGlobalScopes()->count())->toBe(2)
        ->and($fromTemplate->origin_type)->toBe('template')
        ->and($fromTemplate->children()->count())->toBe(2)
        ->and($copy->origin_type)->toBe('duplicate')
        ->and($copy->checklistItems()->count())->toBe(2);
});

test('demo logins see tasks according to the visibility rules', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();
    $member = User::where('email', 'demo.member@tmps.test')->first();

    Passport::actingAs($member);
    $memberTitles = collect($this->getJson(route('task.index', ['paginate' => 50]))->assertOk()->json('data'))->pluck('title');

    Passport::actingAs($manager);
    $managerTitles = collect($this->getJson(route('task.index', ['paginate' => 50]))->assertOk()->json('data'))->pluck('title');

    expect($memberTitles)->toContain('Onboard two new support engineers')
        ->not->toContain('Prepare Q4 engineering budget')
        ->not->toContain('Renew SSL certificates')
        ->and($managerTitles)->toContain('Prepare Q4 engineering budget')
        ->not->toContain('Renew SSL certificates');
});

test('running the demo seeder twice does not duplicate data', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(TaskDemoSeeder::class);

    // 42 from the task and project demos, plus 2 not-started tasks from InsightDemoSeeder.
    expect(Task::withoutGlobalScopes()->count())->toBe(44)
        ->and(DB::table('task_checklist_items')->count())->toBe(30)
        ->and(DB::table('task_dependencies')->count())->toBe(5)
        ->and(User::where('email', 'like', 'demo.%@tmps.test')->count())->toBe(2);
});

test('demo data refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new DemoDataSeeder)->run())->toThrow(RuntimeException::class);
});

test('demo data includes a task spanning two departments', function () {
    $this->seed(DemoDataSeeder::class);

    $task = Task::withoutGlobalScopes()->where('title', 'Announce the customer portal launch')->sole();

    expect($task->orgUnits()->with('department')->get()->pluck('department.name')->sort()->values()->all())
        ->toBe(['Engineering', 'Operations']);
});

test('demo data includes tasks waiting for review, sent back and approved', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();

    Passport::actingAs($manager);
    $toReview = collect($this->getJson(route('task.index', ['involvement' => 'reviewing']))->assertOk()->json('data'));

    expect($toReview->pluck('status.category', 'title')->all())->toEqualCanonicalizing([
        'Write the deployment runbook' => 'review',
        'Update the API rate limit docs' => 'in_progress',
        'Rotate the staging database password' => 'done',
    ]);
});

test('demo data gives the demo logins saved views for each layout', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);

    $manager = User::where('email', 'demo.manager@tmps.test')->first();
    $views = TaskSavedView::where('user_id', $manager->id)->get();

    // TaskViewDemoSeeder adds 5 for the manager and 2 for the member; SharedViewDemoSeeder 3 and 1 more.
    expect($views)->toHaveCount(8)
        ->and($views->pluck('layout')->unique()->sort()->values()->all())->toBe(['board', 'calendar', 'list', 'table', 'timeline'])
        ->and($views->firstWhere('name', 'Portal plan')->filters)->toHaveKey('project_id')
        ->and(TaskSavedView::count())->toBe(11);
});
