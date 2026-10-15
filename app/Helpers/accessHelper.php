<?php

use App\Exceptions\ApiException;
use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

if (! function_exists('resolveEmployeeId')) {
    function resolveEmployeeId(?int $employeeId = null): ?int
    {
        return $employeeId ?? auth('api')->user()?->employee_id;
    }
}

if (! function_exists('getMyPermissions')) {
    function getMyPermissions(int $roleId, bool $isClear = false): Collection
    {
        if ($isClear) {
            cache()->forget("role:{$roleId}:permissions");
        }

        return collect(cache()->rememberForever(
            "role:{$roleId}:permissions",
            fn () => Permission::whereHas('roles', function ($q) use ($roleId) {
                $q->where('roles.id', $roleId);
            })->get()
        ));
    }
}

if (! function_exists('getMyRoles')) {
    function getMyRoles(?int $roleId = null, bool $isClear = false): Collection
    {
        $roleId = $roleId ?? auth('api')->user()->role_id;
        if (empty($roleId)) {
            return collect([]);
        }

        if ($isClear) {
            cache()->forget("employee:{$roleId}:roles");
        }

        return cache()->rememberForever(
            "employee:{$roleId}:roles",
            fn () => Role::whereExists(function ($q) use ($roleId) {
                $q->select(DB::raw(1))
                    ->from('assign_role')
                    ->whereColumn('assign_role.assign_role_id', 'roles.id')
                    ->where('assign_role.role_id', $roleId);
            })->get()
        );
    }
}

if (! function_exists('getMyRoleIds')) {
    function getMyRoleIds(?int $roleId = null, bool $isClear = false): array
    {
        $roleId = $roleId ?? auth('api')->user()->role_id;
        if (empty($roleId)) {
            return [];
        }

        if ($isClear) {
            cache()->forget("employee:{$roleId}:role_ids");
        }

        return collect(cache()->rememberForever(
            "employee:{$roleId}:role_ids",
            fn () => getMyRoles($roleId, $isClear)->pluck('id')->values()
        ))->toArray();
    }
}

if (! function_exists('getMyAllPermissionIds')) {
    function getMyAllPermissionIds(int $roleId, bool $isClear = false): array
    {
        if ($isClear) {
            cache()->forget("role:{$roleId}:permission_all_ids");
        }

        return cache()->rememberForever(
            "role:{$roleId}:permission_all_ids",
            fn () => Permission::whereHas('roles', function ($q) use ($roleId) {
                $q->whereIn('roles.id', [$roleId, ...getMyRoleIds($roleId)]);
            })->pluck('permissions.id')->toArray()
        );
    }
}

if (! function_exists('getMyCompanies')) {
    function getMyCompanies(?int $userId = null, bool $isClear = false): Collection
    {
        $userId = $userId ?? auth('api')->id();

        if ($isClear) {
            cache()->forget("user:{$userId}:companies");
        }

        return collect(cache()->rememberForever(
            "user:{$userId}:companies",
            fn () => Company::whereExists(function ($q) use ($userId) {
                $q->select(DB::raw(1))
                    ->from('user_company_scopes')
                    ->whereColumn('user_company_scopes.company_id', 'companies.id')
                    ->where('user_company_scopes.user_id', $userId);
            })->get()
        ));
    }
}

if (! function_exists('getMyCompanyIds')) {
    function getMyCompanyIds(?int $userId = null, bool $isClear = false): array
    {
        $userId = $userId ?? auth('api')->id();

        if ($isClear) {
            cache()->forget("user:{$userId}:company_ids");
        }

        return collect(cache()->rememberForever(
            "user:{$userId}:company_ids",
            fn () => getMyCompanies($userId, $isClear)->pluck('id')->values()
        ))->toArray();
    }
}

if (! function_exists('isCompanyAccessible')) {
    function isCompanyAccessible(int $id, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (! $user->check('all.company.access')) {
            if (! in_array($id, getMyCompanyIds($user->id))) {
                throw new ApiException('You do not have access to this company.', 403);
            }
        }
    }
}

if (! function_exists('getMyBranches')) {
    function getMyBranches(?int $userId = null, bool $isClear = false): Collection
    {
        $userId = $userId ?? auth('api')->id();

        if ($isClear) {
            cache()->forget("user:{$userId}:branches");
        }

        return collect(cache()->rememberForever(
            "user:{$userId}:branches",
            fn () => Branch::withoutGlobalScope('company')
                ->whereExists(function ($q) use ($userId) {
                    $q->select(DB::raw(1))
                        ->from('user_branch_scopes')
                        ->whereColumn('user_branch_scopes.branch_id', 'branches.id')
                        ->where('user_branch_scopes.user_id', $userId);
                })->get()
        ));
    }
}

if (! function_exists('getMyBranchIds')) {
    function getMyBranchIds(?int $userId = null, bool $isClear = false): array
    {
        $userId = $userId ?? auth('api')->id();

        if ($isClear) {
            cache()->forget("user:{$userId}:branch_ids");
        }

        return collect(cache()->rememberForever(
            "user:{$userId}:branch_ids",
            fn () => getMyBranches($userId, $isClear)->pluck('id')->values()
        ))->toArray();
    }
}

if (! function_exists('isBranchAccessible')) {
    function isBranchAccessible(int $id, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (! $user->check('all.branch.access')) {
            if (! in_array($id, getMyBranchIds($user->id))) {
                throw new ApiException('You do not have access to this branch.', 403);
            }
        }
    }
}

if (! function_exists('isCompanyBranchAccessible')) {
    function isCompanyBranchAccessible(array $data, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (! $user->check('all.company.access') && ! empty($data['company'])) {
            if (! in_array($data['company'], getMyCompanyIds($user->id))) {
                throw new ApiException('You do not have access to this company.', 403);
            }
        }
        if (! $user->check('all.branch.access') && ! empty($data['branch'])) {
            if (! in_array($data['branch'], getMyBranchIds($user->id))) {
                throw new ApiException('You do not have access to this branch.', 403);
            }
        }
    }
}

if (! function_exists('getMyDepartments')) {
    function getMyDepartments(?int $employeeId = null, bool $isClear = false): Collection
    {
        $employeeId = $employeeId ?? auth('api')->user()->employee_id;
        if (empty($employeeId)) {
            return collect([]);
        }

        if ($isClear) {
            cache()->forget("employee:{$employeeId}:departments");
        }

        return cache()->rememberForever(
            "employee:{$employeeId}:departments",
            fn () => Department::withoutGlobalScope('company')
                ->withoutGlobalScope('branch')
                ->whereExists(function ($q) use ($employeeId) {
                    $q->select(DB::raw(1))
                        ->from('department_superiors')
                        ->whereColumn('department_superiors.department_id', 'departments.id')
                        ->where('department_superiors.employee_id', $employeeId)
                        ->where('is_active', true);
                })->get()
        );
    }
}

if (! function_exists('getMyDepartmentIds')) {
    function getMyDepartmentIds(?int $employeeId = null, bool $isClear = false): array
    {
        $employeeId = $employeeId ?? auth('api')->user()->employee_id;
        if (empty($employeeId)) {
            return [];
        }

        if ($isClear) {
            cache()->forget("employee:{$employeeId}:department_ids");
        }

        return cache()->rememberForever(
            "employee:{$employeeId}:department_ids",
            fn () => DB::table('department_superiors')
                ->where('employee_id', $employeeId)
                ->where('is_active', true)
                ->pluck('department_id')->toArray()
        );
    }
}

if (! function_exists('isDepartmentAccessible')) {
    function isDepartmentAccessible(int $id, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (! $user->check('all.department.access')) {
            if (! in_array($id, getMyDepartmentIds($user->employee_id))) {
                throw new ApiException('You do not have access to this department.', 403);
            }
        }
    }
}

if (! function_exists('getMyTeams')) {
    function getMyTeams(?int $employeeId = null, bool $isClear = false): Collection
    {
        $employeeId = $employeeId ?? auth('api')->user()->employee_id;
        if (empty($employeeId)) {
            return collect([]);
        }

        if ($isClear) {
            cache()->forget("employee:{$employeeId}:teams");
        }

        return cache()->rememberForever(
            "employee:{$employeeId}:teams",
            fn () => Team::withoutGlobalScope('company')
                ->withoutGlobalScope('branch')
                ->whereExists(function ($q) use ($employeeId) {
                    $q->select(DB::raw(1))
                        ->from('team_superiors')
                        ->whereColumn('team_superiors.team_id', 'teams.id')
                        ->where('team_superiors.employee_id', $employeeId)
                        ->where('is_active', true);
                })->get()
        );
    }
}

if (! function_exists('getMyTeamIds')) {
    function getMyTeamIds(?int $employeeId = null, bool $isClear = false): array
    {
        $employeeId = $employeeId ?? auth('api')->user()->employee_id;
        if (empty($employeeId)) {
            return [];
        }

        if ($isClear) {
            cache()->forget("employee:{$employeeId}:team_ids");
        }

        return cache()->rememberForever(
            "employee:{$employeeId}:team_ids",
            fn () => DB::table('team_superiors')
                ->where('employee_id', $employeeId)
                ->where('is_active', true)
                ->pluck('team_id')->toArray()
        );
    }
}

if (! function_exists('isTeamAccessible')) {
    function isTeamAccessible(int $id, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (! $user->check('all.team.access')) {
            if (! in_array($id, getMyTeamIds($user->employee_id))) {
                throw new ApiException('You do not have access to this team.', 403);
            }
        }
    }
}
