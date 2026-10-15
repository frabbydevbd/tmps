<?php

namespace App\Models\Authorization;

use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class Role extends Model
{
    use HasFactory, TracksUserActions;
    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean'
    ];

    function subRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'assign_role', 'role_id', 'assign_role_id');
    }

    function mainRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'assign_role',  'assign_role_id', 'role_id');
    }

    function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->accessible()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->firstOrFail();
    }

    public function scopeAccessible(Builder $query, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if (!$user->check('all.role.access')) {
            $query->whereIn('id', getMyRoleIds($user->role_id));
        }
    }

    function scopeDataSearch(Builder $query, array $data): void
    {
        $query->where(function ($q) use ($data) {
            if (!empty($data['search_data'])) {
                $q->where('name', 'like', '%' . $data['search_data'] . '%');
            }
            if (!empty($data['is_active'])) {
                $q->where('is_active', $data['is_active'] == 1 ? true : false);
            }
        });
    }
}
