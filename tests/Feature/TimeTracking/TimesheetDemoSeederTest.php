<?php

use App\Models\TimeTracking\TimeLock;
use App\Models\TimeTracking\Timesheet;
use App\Models\TimeTracking\TimeTimer;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\TimesheetDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('the manager finds the member\'s week waiting and the member has a timer running', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();
    $member = User::where('email', 'demo.member@tmps.test')->first();

    expect(Timesheet::where('employee_id', $member->employee_id)->pluck('status')->sort()->values()->all())->toBe(['approved', 'submitted'])
        ->and(TimeTimer::where('employee_id', $member->employee_id)->exists())->toBeTrue()
        ->and(TimeLock::exists())->toBeTrue();

    Passport::actingAs($manager);
    $this->getJson(route('timesheet.approvals', ['status' => ['submitted']]))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('report.show', ['report' => 'time']))->assertOk();

    Passport::actingAs($member);
    $this->getJson(route('timer.show'))->assertOk()->assertJsonPath('data.is_running', true);
});

test('running the timesheet demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $counts = [Timesheet::count(), TimeLock::count(), TimeTimer::count()];

    $this->seed(TimesheetDemoSeeder::class);

    expect([Timesheet::count(), TimeLock::count(), TimeTimer::count()])->toBe($counts);
});
