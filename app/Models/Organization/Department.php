<?php

namespace App\Models\Organization;

use App\Models\User;
use App\Traits\CompanyBranchAccessScope;
use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Department extends Model
{
   use HasFactory, TracksUserActions, HasActiveScope, CompanyBranchAccessScope;

   protected $guarded = ['id'];

   protected function casts(): array
   {
      return [
         'is_active' => 'boolean',
      ];
   }

   public function company(): BelongsTo
   {
      return $this->belongsTo(Company::class)->withoutGlobalScope('company');
   }

   public function branch(): BelongsTo
   {
      return $this->belongsTo(Branch::class)->withoutGlobalScope('company');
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
      if (!$user->check('all.department.access')) {
         $departmentIds = getMyDepartmentIds($user->employee_id);
         $query->whereIn('id', $departmentIds)
            ->orWhereIn('parent_department_id', $departmentIds)
            ->withoutGlobalScope('company')
            ->withoutGlobalScope('branch');
      }
   }

   public function scopeDataFilter(Builder $query, array $data): void
   {
      $query->where(function ($q) use ($data) {
         if (!empty($data['search_data'])) {
            $q->where('name', 'like', '%' . $data['search_data'] . '%');
         }
         if (!empty($data['company_id'])) {
            $q->where('company_id', $data['company_id']);
         }
         if (!empty($data['branch_id'])) {
            $q->where('branch_id', $data['branch_id']);
         }
         if (!empty($data['is_active'])) {
            $q->where('is_active', $data['is_active'] == 1 ? true : false);
         }
      });
   }
}
