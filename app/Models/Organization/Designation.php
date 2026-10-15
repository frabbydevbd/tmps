<?php

namespace App\Models\Organization;

use App\Traits\CompanyAccessScope;
use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Designation extends Model
{
   use HasFactory, TracksUserActions, HasActiveScope, CompanyAccessScope;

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

   public function scopeDataFilter(Builder $query, array $data): void
   {
      $query->where(function ($q) use ($data) {
         if (!empty($data['search_data'])) {
            $q->where('name', 'like', '%' . $data['search_data'] . '%');
         }
         if (!empty($data['company_id'])) {
            $q->where('company_id', $data['company_id']);
         }
         if (!empty($data['is_active'])) {
            $q->where('is_active', $data['is_active'] == 1 ? true : false);
         }
      });
   }
}
