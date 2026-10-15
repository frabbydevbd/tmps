<?php


function phoneNumberGet($number, $countryCode = null): string | null
{
   if ($countryCode) {
      $country = getCountryCode($countryCode);
   } else {
      $country = [
         'name' => 'Bangladesh',
         'code' => '+880',
         'shortCode' => 'BD',
         'pattern' => '/^(\+88|0088)?01[3-9]\d{8}$/',
         'digit' => -10
      ];
   }
   if ($country) {
      $number = getNumberHelper($number, $country['code'] ?? '+880');
      if (preg_match($country['pattern'], $number)) {
         return $number;
      }
   }
   return null;
}

function phoneNumberGetWithCode($number, $countryCode = null): array
{
   if ($countryCode) {
      $country = getCountryCode($countryCode);
   } else {
      $country = [
         'name' => 'Bangladesh',
         'code' => '+880',
         'shortCode' => 'BD',
         'pattern' => '/^(\+88|0088)?01[3-9]\d{8}$/',
         'digit' => -10
      ];
   }

   $onlyNumber = null;
   $newNumber = null;
   $code = null;

   if ($country) {
      $code = $country['code'] ?? '+880';
      $onlyNumber = getNumberHelper($number, $code, true);
      $number = $code . $onlyNumber;
      if (preg_match($country['pattern'], $number)) {
         $newNumber = $number;
      }
   }
   return [$newNumber, $onlyNumber, $code, $country['shortCode']];
}

function phoneNumberCheck($number, $countryCode = null): bool
{
   if ($countryCode) {
      $country = getCountryCode($countryCode);
   } else {
      $country = [
         'name' => 'Bangladesh',
         'code' => '+880',
         'shortCode' => 'BD',
         'pattern' => '/^(\+88|0088)?01[3-9]\d{8}$/',
         'digit' => -10
      ];
   }

   if ($country) {
      $number = getNumberHelper($number, $country['code'] ?? '+880');
      return preg_match($country['pattern'], $number);
   }
   return false;
}

function getNumberHelper($number, $code, $isOnlyNumber = false): string | null
{
   $bangla  = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
   $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
   $number = str_replace($bangla, $english, $number);
   $countryCode = preg_quote($code, '/');
   $countryCode2 = preg_replace('/[^\d]/', '', $code);
   $pattern = '/^(?:' . $countryCode . '|' . $countryCode2 . '|' . '00' . $countryCode2 . '|' . '0' . $countryCode2 . '|0)/';
   $localNumber = preg_replace($pattern, '', $number);
   $normalizedInput = preg_replace('/[^\d]/', '', $localNumber);
   return trim(($isOnlyNumber ? '' : $code) . $normalizedInput);
}

function getCountryCode(?string $code): array | null
{
   $countries = getNumberDetails();
   if (!$code) {
      return $countries['BD'];
   }
   $key = strtoupper($code);

   return $countries[$key]
      ?? collect($countries)->first(
         fn($c) =>
         $c['code'] === $code || strtoupper($c['name']) === $key || $c['shortCode'] === $key
      )
      ?? $countries['BD'];
}

function getNumberDetails(): array
{
   static $countries = null;
   if ($countries === null) {
      $countries = config('phone_countries');
   }
   return $countries;
}
