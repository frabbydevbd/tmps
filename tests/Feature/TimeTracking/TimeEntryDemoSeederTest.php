<?php

use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\TimeEntryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo logins get time entries they can see in their timesheet', function () {
    $this->seed(DemoDataSeeder::class);
    $member = User::where('email', 'demo.member@tmps.test')->first();

    $entries = TimeEntry::where('employee_id', $member->employee_id)->get();
    $perDay = $entries->groupBy(fn (TimeEntry $entry) => $entry->work_date->toDateString())->map->sum('minutes');

    expect($entries)->not->toBeEmpty()
        ->and($perDay->max())->toBeLessThanOrEqual(TimeEntry::MAX_DAILY_MINUTES)
        ->and($member->check('time-entry.create'))->toBeTrue();

    Passport::actingAs($member);
    $this->getJson(route('my-work.timesheet'))->assertOk();
    $this->getJson(route('time-entry.index'))->assertOk()->assertJsonPath('meta.total', $entries->count());
});

test('running the time demo seeder again keeps existing entries', function () {
    $this->seed(DemoDataSeeder::class);
    $count = TimeEntry::count();

    $this->seed(TimeEntryDemoSeeder::class);

    expect(TimeEntry::count())->toBe($count);
});
