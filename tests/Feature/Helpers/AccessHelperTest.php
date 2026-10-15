<?php

use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('get my companies returns only companies scoped to the user', function () {
    $user = createUser();
    $scopedCompany = Company::factory()->create();
    Company::factory()->create();

    DB::table('user_company_scopes')->insert([
        'user_id' => $user->id,
        'company_id' => $scopedCompany->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $companies = getMyCompanies($user->id);

    expect($companies)->toHaveCount(1);
    expect($companies->first()->id)->toBe($scopedCompany->id);
});

test('get my companies returns empty collection when user has no scoped companies', function () {
    $user = createUser();
    Company::factory()->create();

    $companies = getMyCompanies($user->id);

    expect($companies)->toBeEmpty();
});

test('get my role ids returns empty array when role id is missing', function () {
    expect(getMyRoleIds(0))->toBe([]);
});

test('company and branch scoped models can be queried without an authenticated user', function () {
    $company = Company::factory()->create();
    Branch::factory()->create(['company_id' => $company->id]);
    Department::factory()->create(['company_id' => $company->id]);

    expect(Branch::count())->toBe(1)
        ->and(Department::count())->toBe(1);
});
