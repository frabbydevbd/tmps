<?php

namespace App\Services\Organization;

use App\Models\Organization\Designation;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class DesignationService
{
   public function getAllDesignation(array $data): LengthAwarePaginator
   {
      return Designation::with([
         'company:id,name',
         'createdBy:id,name,image,email',
         'updatedBy:id,name,image,email'
      ])
         ->dataFilter($data)
         ->orderBy('id', 'desc')
         ->paginate($data['paginate'] ?? config('app.paginate'));
   }

   public function storeDesignation(array $data): Designation
   {
      isCompanyAccessible($data['company_id']);
      $designation = Designation::create($data);
      return $this->loadData($designation);
   }

   public function showDesignation(Designation $designation): Designation
   {
      return $this->loadData($designation);
   }

   public function updateDesignation(array $data, Designation $designation): Designation
   {
      isCompanyAccessible($data['company_id']);
      $designation->update($data);
      return $this->loadData($designation);
   }

   public function destroyDesignation(Designation $designation): bool
   {
      return $designation->delete();
   }

   public function getAllActiveDesignation(): Collection
   {
      return Designation::where('is_active', true)
         ->select('id', 'name')
         ->orderBy('name', 'asc')
         ->get();
   }

   private function loadData(Designation $designation): Designation
   {
      return $designation->load([
         'company:id,name',
         'createdBy:id,name,image,email',
         'updatedBy:id,name,image,email'
      ]);
   }
}