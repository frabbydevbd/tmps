<?php

namespace App\Traits;

use App\Models\Employee\Employee;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait TracksEmployeeActions
{
   protected static function getEmployeeId(): ?int
   {
      if (auth('api')->check()) {
         return auth('api')->user()->employee_id;
      }

      return app()->bound('activity.employee_id')
         ? app('activity.employee_id')
         : null;
   }

   public static function bootTracksEmployeeActions(): void
   {
      // Handle created_by
      static::creating(function ($model) {
         if ($employeeId = static::getEmployeeId()) {
            $model->created_by = $employeeId;
            $model->updated_by = $employeeId;
         }
      });

      // Handle updated_by
      static::updating(function ($model) {
         if ($employeeId = static::getEmployeeId()) {
            $model->updated_by = $employeeId;
         }
      });
   }

   public function createdBy(): BelongsTo
   {
      return $this->belongsTo(Employee::class, 'created_by');
   }

   public function updatedBy(): BelongsTo
   {
      return $this->belongsTo(Employee::class, 'updated_by');
   }
}
