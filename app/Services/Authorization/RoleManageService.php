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

            $userRoleId = $user->role_id;
            cache()->forget("role:{$userRoleId}:permission_all_ids");
            cache()->forget("employee:{$userRoleId}:roles");
            cache()->forget("employee:{$userRoleId}:role_ids");
            cache()->forget("role:{$role->id}:permissions");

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
            $userRoleId = $user->role_id;
            cache()->forget("role:{$userRoleId}:permission_all_ids");
            cache()->forget("role:{$role->id}:permissions");

            return $this->loadData($role);
        });
    }

    public function deleteRole(Role $role): bool
    {
        if (! $role->is_deletable) {
            throw new ApiException('Could not delete!', 403);
        }

        $userRoleId = auth('api')->user()->role_id;
        cache()->forget("role:{$userRoleId}:permission_all_ids");
        cache()->forget("employee:{$userRoleId}:roles");
        cache()->forget("employee:{$userRoleId}:role_ids");
        cache()->forget("role:{$role->id}:permissions");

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

    private function loadData(Role $role): Role
    {
        return $role->load([
            'createdBy:id,name,image,employee_id',
            'updatedBy:id,name,image,employee_id',
        ]);
    }
}
