<?php

use App\Models\Task\Task;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\MyWorkDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('the developer demo login has something in every My Work section', function () {
    $this->seed(DemoDataSeeder::class);
    Passport::actingAs(User::where('email', 'demo.member@tmps.test')->first());

    $overview = $this->getJson(route('my-work.overview'))->assertOk()->json('data');
    $groups = collect($this->getJson(route('my-work.tasks'))->assertOk()->json('data.groups'))->pluck('key');
    $timesheet = $this->getJson(route('my-work.timesheet'))->assertOk()->json('data');
    $history = $this->getJson(route('my-work.history'))->assertOk()->json('data');

    expect($overview['counts']['due_today'])->toBeGreaterThanOrEqual(2)
        ->and($overview['counts']['reviewing'])->toBeGreaterThanOrEqual(1)
        ->and($overview['counts']['supporting'])->toBeGreaterThanOrEqual(1)
        ->and($overview['counts']['completed_this_week'])->toBeGreaterThanOrEqual(1)
        ->and($overview['goals'])->not->toBeEmpty()
        ->and($groups)->toContain('due:overdue', 'due:today', 'due:week', 'due:later')
        ->and($timesheet['totals']['logged_minutes'])->toBeGreaterThan(0)
        ->and($history['totals']['completed'])->toBeGreaterThanOrEqual(5)
        ->and($history['totals']['on_time'])->toBeLessThan($history['totals']['completed']);
});

test('the developer demo login has a meeting record in My Work', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);
    Passport::actingAs(User::where('email', 'demo.member@tmps.test')->first());

    $record = $this->getJson(route('my-work.meetings', ['timezone' => 'Asia/Dhaka']))->assertOk()->json('data');
    $history = $this->getJson(route('my-work.history', ['timezone' => 'Asia/Dhaka']))->assertOk()->json('data');

    expect($record['upcoming'])->not->toBeEmpty()
        ->and($record['totals']['attended'])->toBeGreaterThanOrEqual(1)
        // Plus the standup item the meeting preparation demo leaves open.
        ->and(collect($record['action_items'])->pluck('title')->sort()->values()->all())->toBe(['Add CI failure alerts to the team channel', 'Unblock the staging deploy pipeline'])
        ->and($history['totals']['meetings'])->toBeGreaterThanOrEqual(1);
});

test('running the My Work demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $count = Task::withoutGlobalScopes()->count();

    $this->seed(MyWorkDemoSeeder::class);

    expect(Task::withoutGlobalScopes()->count())->toBe($count);
});
