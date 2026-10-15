<?php

use App\Http\Controllers\v1\Authentication\AuthController;
use App\Http\Controllers\v1\Authentication\LoginLogController;
use App\Http\Controllers\v1\Authentication\TwoFactorAuthController;
use App\Http\Controllers\v1\Authorization\RoleManageController;
use App\Http\Controllers\v1\Configaration\GenderController;
use App\Http\Controllers\v1\Employee\Employee\EmployeeController;
use App\Http\Controllers\v1\Organization\BranchController;
use App\Http\Controllers\v1\Organization\CompanyController;
use App\Http\Controllers\v1\Organization\DepartmentController;
use App\Http\Controllers\v1\Organization\DesignationController;
use App\Http\Controllers\v1\Organization\TeamController;
use Illuminate\Support\Facades\Route;

Route::post('/login-sso', [AuthController::class, 'loginWithSSO']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('check', [AuthController::class, 'check']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/login/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])
    ->middleware('throttle:6,1')
    ->name('login.two-factor-challenge');

Route::middleware(['auth:api', 'admin'])->group(function () {
    Route::get('permissions', [AuthController::class, 'permissions']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::post('account/login-logs', [LoginLogController::class, 'index'])->name('login-log.index');
    Route::post('account/login-logs/{loginLog}/logout', [LoginLogController::class, 'logout'])->name('login-log.logout');
    Route::post('account/change-password', [AuthController::class, 'changePassword'])->name('account.change-password');

    Route::prefix('account/two-factor')->group(function () {
        Route::get('/', [TwoFactorAuthController::class, 'status'])->name('two-factor.status');
        Route::post('generate-secret', [TwoFactorAuthController::class, 'generateSecret'])->name('two-factor.generate-secret');
        Route::post('enable', [TwoFactorAuthController::class, 'enable'])->name('two-factor.enable');
        Route::post('disable', [TwoFactorAuthController::class, 'disable'])->name('two-factor.disable');
        Route::post('recovery-codes', [TwoFactorAuthController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    });

    Route::apiResource('role', RoleManageController::class)->middleware('permission:role');
    Route::get('roles/active', [RoleManageController::class, 'activeRoles'])->name('role.active');
    Route::get('/all-permissions', [RoleManageController::class, 'groupWisePermissions'])->name('role.all.permission');

    Route::prefix('organization')->group(function () {
        Route::apiResource('company', CompanyController::class)->middleware('permission:company');
        Route::get('active/companies', [CompanyController::class, 'getActiveCompany'])->name('company.active');

        Route::apiResource('branch', BranchController::class)->middleware('permission:branch');
        Route::get('active/branches', [BranchController::class, 'getActiveBranch'])->name('branch.active');
        Route::get('company/{company}/branches', [BranchController::class, 'getBranchesByCompany'])->name('branch.by-company');

        Route::apiResource('department', DepartmentController::class)->middleware('permission:department');
        Route::get('active/departments', [DepartmentController::class, 'getActiveDepartment'])->name('department.active');

        Route::apiResource('team', TeamController::class)->middleware('permission:team');
        Route::get('active/teams', [TeamController::class, 'getActiveTeam'])->name('team.active');

        Route::apiResource('designation', DesignationController::class)->middleware('permission:designation');
        Route::get('active/designations', [DesignationController::class, 'getActiveDesignation'])->name('designation.active');
    });

    Route::prefix('employee')->group(function () {
        Route::apiResource('employee', EmployeeController::class)->only(['index', 'store', 'show'])->middleware('permission:employee');

        Route::prefix('employee/{employee}')->middleware('employee.access')->group(function () {
            Route::put('/', [EmployeeController::class, 'update'])->middleware('permission:employee')->name('employee.update');
        });
    });

    Route::prefix('configuration')->group(function () {
        Route::apiResource('gender', GenderController::class)->middleware('permission:gender');
        Route::get('active/genders', [GenderController::class, 'getActiveGender'])->name('gender.active');
        Route::post('gender/rearrange', [GenderController::class, 'rearrange'])->middleware('permission:gender')->name('gender.rearrange');
    });
});
