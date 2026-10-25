<?php

use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingFeedback;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\FollowUpDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data has deferral history, feedback and overdue notices', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();

    expect(MeetingActionItem::where('deferral_count', 2)->exists())->toBeTrue()
        ->and(MeetingFeedback::count())->toBeGreaterThan(0)
        ->and($manager->notifications()->where('data->kind', 'action_escalated')->exists())->toBeTrue();

    Passport::actingAs($manager);
    $this->getJson(route('report.show', ['report' => 'meetings']))->assertOk()->assertJsonPath('data.totals.actions_repeatedly_deferred', 1);
});

test('running the follow-up demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $counts = [MeetingFeedback::count(), MeetingActionItem::sum('deferral_count'), User::where('email', 'demo.manager@tmps.test')->first()->notifications()->count()];

    $this->seed(FollowUpDemoSeeder::class);

    expect([MeetingFeedback::count(), MeetingActionItem::sum('deferral_count'), User::where('email', 'demo.manager@tmps.test')->first()->notifications()->count()])->toBe($counts);
});
