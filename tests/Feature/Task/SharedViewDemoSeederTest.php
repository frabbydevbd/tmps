<?php

use App\Models\Task\TaskSavedView;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\SharedViewDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('the member sees the manager\'s shared table and calendar views', function () {
    $this->seed(DemoDataSeeder::class);
    $member = User::where('email', 'demo.member@tmps.test')->first();

    Passport::actingAs($member);
    $shared = collect($this->getJson(route('task-saved-view.index'))->assertOk()->json('data'))->where('is_mine', false);

    expect($shared->pluck('layout')->sort()->values()->all())->toBe(['calendar', 'table'])
        ->and($shared->firstWhere('layout', 'table')['columns'])->toContain('logged');
});

test('running the shared view demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $count = TaskSavedView::count();

    $this->seed(SharedViewDemoSeeder::class);

    expect(TaskSavedView::count())->toBe($count);
});
