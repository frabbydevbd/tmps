<?php

namespace App\Models\Organization;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentSuperior extends Model
{
   use HasFactory, TracksUserActions;

   protected $guarded = ['id'];

   protected function casts(): array
   {
      return [
         'is_active' => 'boolean',
      ];
   }
}
