<?php

use App\Models\Meeting\Meeting;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\MeetingRequestDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data has requests waiting for the member and the manager', function () {
    $this->seed(DemoDataSeeder::class);
    $member = User::where('email', 'demo.member@tmps.test')->first();
    $manager = User::where('email', 'demo.manager@tmps.test')->first();

    Passport::actingAs($member);
    $this->getJson(route('meeting.requests'))->assertOk()->assertJsonCount(2, 'data.waiting_for_me');

    Passport::actingAs($manager);
    $this->getJson(route('meeting.requests'))
        ->assertJsonCount(2, 'data.my_requests')
        ->assertJsonCount(1, 'data.waiting_for_me');
    expect($manager->notifications()->where('data->kind', 'meeting_request')->exists())->toBeTrue();
});

test('running the request demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $count = Meeting::where('status', Meeting::STATUS_REQUESTED)->count();

    $this->seed(MeetingRequestDemoSeeder::class);

    expect(Meeting::where('status', Meeting::STATUS_REQUESTED)->count())->toBe($count);
});
