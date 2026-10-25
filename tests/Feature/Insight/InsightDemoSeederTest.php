<?php

use App\Models\Insight\RiskAcknowledgement;
use App\Models\Task\Task;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\InsightDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data gives the manager risks and workload suggestions', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();
    Passport::actingAs($manager);

    $risks = $this->getJson(route('insight.risks', ['state' => 'all']))->assertOk()->json('data.risks');

    expect(collect($risks)->pluck('rule')->unique()->all())->toContain('inactive', 'over_capacity')
        ->and(RiskAcknowledgement::count())->toBe(1)
        ->and(Task::where('title', 'Prepare the Q4 load-test report')->value('code'))->not->toBeNull();
    $this->getJson(route('workload.recommendations'))->assertOk()->assertJsonPath('data.suggestions.0.from.name', 'Karim Hasan');
});

test('running the insight demo seeder again adds nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $counts = [Task::withoutGlobalScopes()->count(), RiskAcknowledgement::count()];

    $this->seed(InsightDemoSeeder::class);

    expect([Task::withoutGlobalScopes()->count(), RiskAcknowledgement::count()])->toBe($counts);
});
