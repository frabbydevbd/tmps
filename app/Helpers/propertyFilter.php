<?php

use Illuminate\Support\Facades\DB;

function applyPropertyFilter($query, $properties, $tableMain, $tableOption, $tableValue, $foreignColumn, $localColumn): void
{
   if ($properties->isEmpty()) return;
   $optionProperties = $properties->whereNotNull('property_id')->whereIn('field_type', [
      'multiple_checkbox',
      'radio_select',
      'dropdown_select',
      'dropdown_multiple_select'
   ]);

   $otherProperties = $properties->whereNotNull('property_id')->whereIn('field_type', [
      'number',
      'single_checkbox',
      'datepicker',
      'datetime_picker'
   ]);

   if ($optionProperties->isNotEmpty()) {
      foreach ($optionProperties as $prop) {
         $query->whereExists(function ($q) use ($prop, $tableMain, $tableOption, $foreignColumn, $localColumn) {
            $q->select(DB::raw(1))
               ->from($tableOption)
               ->whereColumn("$tableOption.$foreignColumn", "$tableMain.$localColumn");

            $q->where("$tableOption.property_id", $prop['property_id']);
            if (!empty($prop['value'])) {
               $q->where(function ($q) use ($prop, $tableOption) {
                  $q->whereIn("$tableOption.property_option_id", $prop['value']);

                  if (!empty($prop['from_date'])) {
                     $q->whereDate("$tableOption.created_at", '>=', $prop['from_date']);
                  }
                  if (!empty($prop['to_date'])) {
                     $q->whereDate("$tableOption.created_at", '<=', $prop['to_date']);
                  }
               });
            }
         });
      }
   }


   if ($otherProperties->isNotEmpty()) {
      foreach ($otherProperties as $prop) {
         $query->whereExists(function ($q) use ($prop, $tableMain, $tableValue, $foreignColumn, $localColumn) {
            $q->select(DB::raw(1))
               ->from($tableValue)
               ->whereColumn("$tableValue.$foreignColumn", "$tableMain.$localColumn");

            if (!empty($prop['property_id'])) {
               $q->where(function ($q) use ($prop, $tableValue) {
                  $q->where("$tableValue.property_id", $prop['property_id']);

                  if (in_array($prop['field_type'], ['datepicker', 'datetime_picker'])) {
                     if (!empty($prop['from_date'])) {
                        $q->whereDate("$tableValue.value", '>=', $prop['from_date']);
                     }
                     if (!empty($prop['to_date'])) {
                        $q->whereDate("$tableValue.value", '<=', $prop['to_date']);
                     }
                  } else if ($prop['field_type'] === 'number') {
                     if (!empty($prop['min'])) {
                        $q->whereRaw("CAST($tableValue.value AS DECIMAL(15,2)) >= ?", [(float) $prop['min']]);
                     }

                     if (!empty($prop['max'])) {
                        $q->whereRaw("CAST($tableValue.value AS DECIMAL(15,2)) <= ?", [(float) $prop['max']]);
                     }
                  } else if ($prop['field_type'] === 'single_checkbox' && !empty($prop['value'])) {
                     $q->where("$tableValue.value", $prop['value']);
                  }

                  if (in_array($prop['field_type'], ['number', 'single_checkbox'])) {
                     if (!empty($prop['from_date'])) {
                        $q->whereDate("$tableValue.created_at", '>=', $prop['from_date']);
                     }
                     if (!empty($prop['to_date'])) {
                        $q->whereDate("$tableValue.created_at", '<=', $prop['to_date']);
                     }
                  }
               });
            }
         });
      }
   }
}
