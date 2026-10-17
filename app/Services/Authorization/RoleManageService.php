<?php

namespace App\Services\Authorization;

use App\Exceptions\ApiException;
use App\Models\Authorization\Permission;
use App\Models\Authorization\PermissionGroup;
use App\Models\Authorization\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RoleManageService
{
    public function getRoles(array $data): LengthAwarePaginator
    {
        return Role::with([
            'createdBy:id,name,image,employee_id',
            'updatedBy:id,name,image,employee_id',
        ])
            ->withCount('permissions')
            ->dataSearch($data)
            ->accessible()
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeRole(array $data): Role
    {
        return DB::transaction(function () use ($data) {
            $role = Role::create($data);
            $user = auth('api')->user();

            $permissionIds = Permission::whereIn('id', $data['permissions'] ?? [])
                ->where(function ($q) use ($user) {
                    if (! $user->check('all.role.access')) {
                        $q->whereIn('id', getMyAllPermissionIds($user->role_id));
                    }
                })
                ->pluck('id')->toArray();

            $role->permissions()->sync($permissionIds);
            $user->role->subRoles()->syncWithoutDetaching($role->id);

            $this->forgetRoleCaches($role);

            $role->permissions_count = count($permissionIds);

            return $this->loadData($role);
        });
    }

    public function getRole(Role $role): Role
    {
        $role->permission_id = $role->permissions()->pluck('permissions.id');

        return $role;
    }

    public function updateRole(array $data, Role $role): Role
    {
        return DB::transaction(function () use ($data, $role) {
            $role->update($data);
            $user = auth('api')->user();

            $permissionIds = Permission::whereIn('id', $data['permissions'] ?? [])
                ->where(function ($q) use ($user) {
                    if (! $user->check('all.role.access')) {
                        $q->whereIn('id', getMyAllPermissionIds($user->role_id));
                    }
                })
                ->pluck('id')->toArray();

            if ($role->is_deletable) {
                $role->permissions()->sync($permissionIds);
            } else {
                $role->permissions()->syncWithoutDetaching($permissionIds);
            }

            $role->permissions_count = count($permissionIds);
            $this->forgetRoleCaches($role);

            return $this->loadData($role);
        });
    }

    public function deleteRole(Role $role): bool
    {
        if (! $role->is_deletable) {
            throw new ApiException('Could not delete!', 403);
        }

        $this->forgetRoleCaches($role);

        return $role->delete();
    }

    public function getPermissions(): Collection
    {
        $user = auth('api')->user();
        $permissionIds = [];
        if (! $user->check('all.role.access')) {
            $permissionIds = getMyAllPermissionIds($user->role_id);
        }

        $query = PermissionGroup::query()
            ->select('id', 'name');

        if (! $user->check('all.role.access')) {
            $query->whereHas('permissions', function ($q) use ($permissionIds) {
                $q->whereIn('permissions.id', $permissionIds);
            });
        }

        $query->with([
            'permissions' => function ($q) use ($user, $permissionIds) {
                if (! $user->check('all.role.access')) {
                    $q->whereIn('permissions.id', $permissionIds);
                }
            },
        ]);

        return $query->orderBy('id', 'ASC')->get();
    }

    public function getActiveRoles(array $data): LengthAwarePaginator|Collection
    {
        $role = Role::where('is_active', true)
            ->dataSearch($data)
            ->accessible()
            ->select('id', 'name')
            ->orderBy('id', 'DESC');

        if (! empty($data['paginate']) || ! empty($data['page'])) {
            return $role->paginate($data['paginate'] ?? config('app.paginate'));
        }

        return $role->get();
    }

    /**
     * Clear the role's permission cache and the cached assignable roles and
     * permissions of every role that can assign it.
     */
    private function forgetRoleCaches(Role $role): void
    {
        $parentRoleIds = $role->mainRoles()
            ->pluck('roles.id')
            ->push(auth('api')->user()->role_id)
            ->unique();

        foreach ($parentRoleIds as $parentRoleId) {
            cache()->forget("role:{$parentRoleId}:permission_all_ids");
            cache()->forget("employee:{$parentRoleId}:roles");
            cache()->forget("employee:{$parentRoleId}:role_ids");
        }

        cache()->forget("role:{$role->id}:permissions");
        cache()->forget("role:{$role->id}:permission_all_ids");
    }

    private function loadData(Role $role): Role
    {
        return $role->load([
            'createdBy:id,name,image,employee_id',
            'updatedBy:id,name,image,employee_id',
        ]);
    }
}
