<?php

use App\Models\Project\Project;
use App\Models\Project\ProjectTemplate;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\PortfolioDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data fills the portfolio once', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(PortfolioDemoSeeder::class);

    $portal = Project::where('name', 'Customer self-service portal')->first();
    expect($portal->deliverables()->pluck('status')->sort()->values()->all())->toBe(['accepted', 'in_progress', 'planned', 'submitted'])
        ->and($portal->costEntries()->count())->toBe(4)
        ->and(DB::table('project_dependencies')->count())->toBe(2)
        ->and(ProjectTemplate::withoutGlobalScopes()->count())->toBe(1);

    Passport::actingAs(User::where('email', 'demo.manager@tmps.test')->first());
    $rows = collect($this->getJson(route('project.portfolio'))->assertOk()->json('data'))->keyBy('name');

    expect($rows['CI reliability']['health']['level'])->toBe('off_track')
        ->and(collect($rows['Company website refresh']['health']['reasons'])->pluck('code'))->toContain('upstream_late')
        ->and(collect($rows['Customer self-service portal']['health']['reasons'])->pluck('code'))->toContain('deliverable_late');
});
