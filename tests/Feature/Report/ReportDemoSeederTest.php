<?php

use App\Models\Project\ProjectMilestone;
use App\Models\Report\ReportSchedule;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\ReportDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data gives the manager scheduled reports and a moved milestone', function () {
    $this->seed(DemoDataSeeder::class);
    $manager = User::where('email', 'demo.manager@tmps.test')->first();

    expect(ReportSchedule::where('user_id', $manager->id)->count())->toBe(2)
        ->and(ProjectMilestone::where('name', 'Pipeline green for a week')->value('reschedule_count'))->toBe(1);

    Passport::actingAs($manager);
    foreach (['recurring', 'meetings', 'milestones'] as $report) {
        $this->getJson(route('report.show', ['report' => $report]))->assertOk();
    }
});

test('running the report demo seeder again changes nothing', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(ReportDemoSeeder::class);

    expect(ReportSchedule::count())->toBe(2)
        ->and(ProjectMilestone::where('name', 'Pipeline green for a week')->value('reschedule_count'))->toBe(1);
});
