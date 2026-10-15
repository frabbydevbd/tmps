<?php

namespace App\Models\Organization;

use App\Models\User;
use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Company extends Model
{
   use HasFactory, TracksUserActions, HasActiveScope;

   protected $guarded = ['id'];

   protected function casts(): array
   {
      return [
         'is_active' => 'boolean',
      ];
   }

   protected static function booted(): void
   {
      static::creating(function (Company $company): void {
         if (empty($company->slug)) {
            $company->slug = Str::slug($company->name);
         }
      });
   }

   public function scopeAccessible(Builder $query, ?User $user = null): void
   {
      $user = $user ?? auth('api')->user();
      if (!$user->check('all.company.access')) {
         $query->whereIn('id', getMyCompanyIds($user->id));
      }
   }

   public function scopeDataFilter(Builder $query, array $data): void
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
