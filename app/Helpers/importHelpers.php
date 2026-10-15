<?php

if (!function_exists('normalize_text')) {
   function normalize_text($text)
   {
      if (!$text) return '';
      $text = mb_strtolower($text, 'UTF-8');
      $text = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', $text);
      return trim($text);
   }
}

if (!function_exists('fuzzy_match')) {
   function fuzzy_match($input, $collection, int $min = 0): array
   {
      $inputNorm = normalize_text($input);
      $best = $collection[$inputNorm] ?? null;
      if ($best) return [$best, 100];
      $score = 0;
      foreach ($collection as $item) {
         similar_text($inputNorm, $item['norm'], $percent);
         if ($percent > $score) {
            $score = $percent;
            $best = $item;
         }
      }
      if ($best && $score >= $min) {
         $score = round($score);
         return [$best, $score];
      }
      return [null, 0];
   }
}
