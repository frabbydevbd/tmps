<?php

use App\Models\Project\Project;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\ProjectDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data builds projects in every status with their tasks and history', function () {
    $this->seed(DemoDataSeeder::class);

    $projects = Project::withCount('tasks')->get()->keyBy('name');
    expect($projects->pluck('status')->unique()->sort()->values()->all())
        ->toBe(['active', 'cancelled', 'completed', 'on_hold', 'planning'])
        ->and($projects['Customer self-service portal']->tasks_count)->toBeGreaterThan(4)
        ->and($projects['Company website refresh']->tasks_count)->toBe(0)
        ->and($projects['Legacy reporting migration']->archived_at)->not->toBeNull()
        ->and($projects['Infrastructure hardening']->activities()->pluck('event')->all())
        ->toBe(['created', 'status_changed', 'status_changed']);
});

test('demo logins see the projects they are involved in', function () {
    $this->seed(DemoDataSeeder::class);

    Passport::actingAs(User::where('email', 'demo.member@tmps.test')->first());
    $memberNames = collect($this->getJson(route('project.index'))->assertOk()->json('data'))->pluck('name');

    Passport::actingAs(User::where('email', 'demo.manager@tmps.test')->first());
    $managerNames = collect($this->getJson(route('project.index'))->assertOk()->json('data'))->pluck('name');

    expect($memberNames)->toContain('Customer self-service portal', 'CI reliability')
        ->not->toContain('Infrastructure hardening')
        ->and($managerNames)->toContain('Customer self-service portal', 'Company website refresh', 'CI reliability')
        ->not->toContain('Infrastructure hardening');
});

test('running the project demo seeder twice does not duplicate projects', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(ProjectDemoSeeder::class);

    expect(Project::count())->toBe(6);
});
