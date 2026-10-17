<?php

use App\Models\Task\Task;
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
    expect($tasks)->toHaveCount(15)
        ->and($tasks->pluck('status.category')->unique()->sort()->values()->all())
        ->toBe(['cancelled', 'done', 'in_progress', 'review', 'todo'])
        ->and($tasks->whereNotNull('archived_at'))->toHaveCount(1)
        ->and($tasks->whereNotNull('parent_id'))->toHaveCount(5);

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
        ->and(DB::table('task_checklist_items')->count())->toBe(13);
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

    expect(Task::withoutGlobalScopes()->count())->toBe(15)
        ->and(DB::table('task_checklist_items')->count())->toBe(13)
        ->and(DB::table('task_dependencies')->count())->toBe(5)
        ->and(User::where('email', 'like', 'demo.%@tmps.test')->count())->toBe(2);
});

test('demo data refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new DemoDataSeeder)->run())->toThrow(RuntimeException::class);
});
