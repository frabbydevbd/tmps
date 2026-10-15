<?php

namespace App\Services\Configaration;

use App\Models\Configaration\Gender;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;

final class GenderService
{
   public function getAllGender(array $data): LengthAwarePaginator
   {
      return Gender::with([
         'createdBy:id,name,image,email',
         'updatedBy:id,name,image,email'
      ])
         ->dataFilter($data)
         ->orderBy('display_order', 'asc')
         ->paginate($data['paginate'] ?? config('app.paginate'));
   }

   public function storeGender(array $data): Gender
   {
      $data['display_order'] = (int) Gender::max('display_order') + 1;
      $gender = Gender::create($data);
      return $this->loadData($gender);
   }

   public function showGender(Gender $gender): Gender
   {
      return $this->loadData($gender);
   }

   public function updateGender(array $data, Gender $gender): Gender
   {
      $gender->update($data);
      return $this->loadData($gender);
   }

   public function destroyGender(Gender $gender): bool
   {
      return $gender->delete();
   }

   public function getAllActiveGender(): Collection
   {
      return Gender::where('is_active', true)
         ->select('id', 'name')
         ->orderBy('display_order', 'asc')
         ->get();
   }

   public function rearrangeGender(array $data): string
   {
      return DB::transaction(function () use ($data) {
         $cases = [];
         $ids = [];
         foreach ($data['gender_ids'] as $index => $id) {
            $id = (int) $id;
            $cases[] = "WHEN id = {$id} THEN " . ($index + 1);
            $ids[] = $id;
         }
         $caseSql = implode(' ', $cases);
         DB::update("UPDATE `genders` SET `display_order` = CASE {$caseSql} END WHERE `id` IN (" . implode(',', $ids) . ')');
         return 'Updated successfully.';
      });
   }

   private function loadData(Gender $gender): Gender
   {
      return $gender->load([
         'createdBy:id,name,image,email',
         'updatedBy:id,name,image,email'
      ]);
   }
}