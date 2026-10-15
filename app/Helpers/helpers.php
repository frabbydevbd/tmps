<?php

use Carbon\Carbon;

function format_bdt($number, $decimals = 0, $symbol = '৳')
{
    $parts = explode('.', number_format($number, $decimals, '.', ''));

    $integerPart = $parts[0];
    $decimalPart = isset($parts[1]) ? $parts[1] : null;

    // Get the last 3 digits
    $lastThree = substr($integerPart, -3);
    $restUnits = substr($integerPart, 0, -3);

    if ($restUnits != '') {
        $restUnits = preg_replace("/\B(?=(\d{2})+(?!\d))/", ",", $restUnits);
        $formatted = $restUnits . ',' . $lastThree;
    } else {
        $formatted = $lastThree;
    }

    if ($decimals > 0 && $decimalPart) {
        $formatted .= '.' . $decimalPart;
    }

    return $formatted . $symbol;
}

if (!function_exists('formatNumber')) {
    /**
     * Format phone number.
     * @param string $number The phone number to format.
     * @return string The formatted phone number.
     */
    function formatNumber($number)
    {
        if ($number) {
            $number = str_replace([' ', '-', '(', ')'], '', $number);
            return preg_replace('/^(?:\+?880|0)?/', '+880', $number);
        }
        return $number;
    }
}

if (!function_exists('formatNumberWithouCode')) {
    /**
     * Format phone number.
     * @param string $number The phone number to format.
     * @return string The formatted phone number.
     */
    function formatNumberWithouCode($number)
    {
        if ($number) {
            $number = str_replace([' ', '-', '(', ')'], '', $number);
            return preg_replace('/^(?:\+?880|0)?/', '0', $number);
        }
        return $number;
    }
}

if (!function_exists('numberToWords')) {
    /**
     * Convert number to words.
     * @param int $num The number to convert.
     * @return string The number converted to words.
     */
    function numberToWords($num)
    {
        $ones = [
            0 => "zero",
            1 => "one",
            2 => "two",
            3 => "three",
            4 => "four",
            5 => "five",
            6 => "six",
            7 => "seven",
            8 => "eight",
            9 => "nine",
            10 => "ten",
            11 => "eleven",
            12 => "twelve",
            13 => "thirteen",
            14 => "fourteen",
            15 => "fifteen",
            16 => "sixteen",
            17 => "seventeen",
            18 => "eighteen",
            19 => "nineteen"
        ];

        $tens = [
            2 => "twenty",
            3 => "thirty",
            4 => "forty",
            5 => "fifty",
            6 => "sixty",
            7 => "seventy",
            8 => "eighty",
            9 => "ninety"
        ];

        $thousands = ["", "thousand", "million", "billion", "trillion"];

        if ($num == 0) {
            return "Zero";
        }

        $words = "";
        $i = 0;

        while ($num > 0) {
            $rem = $num % 1000;
            if ($rem != 0) {
                $str = "";
                if ($rem >= 100) {
                    $str .= $ones[(int)($rem / 100)] . " hundred ";
                    $rem %= 100;
                }
                if ($rem > 0) {
                    if ($rem < 20) {
                        $str .= $ones[$rem] . " ";
                    } else {
                        $str .= $tens[(int)($rem / 10)] . " ";
                        if ($rem % 10 > 0) {
                            $str .= $ones[$rem % 10] . " ";
                        }
                    }
                }
                $words = $str . $thousands[$i] . " " . $words;
            }
            $num = (int)($num / 1000);
            $i++;
        }

        return ucfirst(trim($words));
    }
}

if (!function_exists('generateBase64Image')) {
    /**
     * Convert number to words.
     * @param int $num The number to convert.
     * @return string The number converted to words.
     */
    function generateBase64Image(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAuMBgkWnSrwAAAAASUVORK5CYII=';
    }
}

if (!function_exists('getCurrentConcern')) {
    /**
     * Get the current user's concern ID.
     * @return int|null The current user's concern ID or null.
     */
    function getCurrentConcern(): ?int
    {
        return 1;
    }
}

if (!function_exists('flexibleStringToMinutes')) {
    function flexibleStringToMinutes(?string $time = null): int
    {
        if (!$time) return 0;

        $hours = 0;
        $minutes = 0;

        if (preg_match('/(\d+)\s*h/i', $time, $h)) {
            $hours = (int) $h[1];
        }

        if (preg_match('/(\d+)\s*m/i', $time, $m)) {
            $minutes = (int) $m[1];
        }

        return ($hours * 60) + $minutes;
    }
}

if (!function_exists('minutesToString')) {
    function minutesToString(int $totalMinutes = 0): string
    {
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        return "{$hours}h {$minutes}m";
    }
}

if (!function_exists('dynamicRules')) {
    function dynamicRules(array $config, ?string $table = 'lead_property_values', ?string $column = 'value'): array
    {
        $rules = [];

        /* ---------------- Visibility ---------------- */
        if (!($config['propertyShowRule'] ?? true)) {
            return ['nullable'];
        }

        $rules[] = 'nullable';

        /* ---------------- Unique ---------------- */
        if (($config['uniqueValueSelect'] ?? false) && $table && $column) {
            $rules[] = "unique:$table,$column";
        }

        /* ---------------- Number Format ---------------- */
        switch ($config['numberFormat'] ?? null) {
            case 'formatted_number':
                $rules[] = 'numeric';
                break;

            case 'unformatted_number':
                $rules[] = 'regex:/^[0-9]+$/';
                break;

            case 'currency_number':
                $rules[] = 'regex:/^\$?\d+(\.\d{1,2})?$/';
                break;

            case 'percentage_number':
                $rules[] = 'regex:/^(100(\.0+)?|[0-9]{1,2}(\.\d+)?)%?$/';
                break;
        }

        /* ---------------- Min / Max Numbers ---------------- */
        if ($config['setMinimum'] ?? false) {
            $rules[] = 'gte:' . ($config['setMinimumValue'] ?? 0);
        }

        if ($config['setMaxLimit'] ?? false) {
            $rules[] = 'lte:' . ($config['setMaxLimitValue'] ?? 100);
        }

        if ($config['minNumberRule'] ?? false) {
            $rules[] = 'min:' . ($config['minNumberRuleValue'] ?? 0);
        }

        if ($config['maxLimitRule'] ?? false) {
            $rules[] = 'max:' . ($config['maxLimitRuleValue'] ?? 0);
        }

        if ($config['setMaxDecimal'] ?? false) {
            $rules[] = 'regex:/^\d+(\.\d{1,' . ($config['setMaxDecimalValue'] ?? 2) . '})?$/';
        }

        /* ---------------- Phone ---------------- */
        if ($config['setPhoneValidation'] ?? false) {
            $rules[] = 'regex:/^[0-9+\-\s()]+$/';
        }

        if ($config['checkExists'] ?? false) {
            $rules[] = 'exists:property_options,id';
        }

        /* ---------------- Allowed Characters ---------------- */
        switch ($config['allowedCharacters'] ?? null) {
            case 'allow_number_only':
                $rules[] = 'regex:/^[0-9]+$/';
                break;

            case 'dont_allow_symbol_spacial':
                $rules[] = 'regex:/^[a-zA-Z0-9\s]+$/';
                break;
        }

        /* ---------------- Spaces ---------------- */
        switch ($config['allowedSpaces'] ?? null) {
            case 'dont_allow_leading_spaces':
                $rules[] = 'regex:/^(?!\s).*$/';
                break;

            case 'dont_allow_spaces':
                $rules[] = 'regex:/^\S+$/';
                break;
        }

        /* ---------------- Case Sensitivity ---------------- */
        switch ($config['caseSensitivity'] ?? null) {
            case 'uppercase_only':
                $rules[] = 'regex:/^[A-Z\s]+$/';
                break;

            case 'lowercase_only':
                $rules[] = 'regex:/^[a-z\s]+$/';
                break;

            case 'title_casing':
                $rules[] = function ($attr, $value, $fail) {
                    if ($value !== ucwords(strtolower($value))) {
                        $fail('The value must be in title case.');
                    }
                };
                break;
        }

        /* ---------------- Date Rules ---------------- */
        switch ($config['allowDates'] ?? null) {
            case 'any_date':
                $rules[] = 'date';
                break;

            case 'future_date':
                $rules[] = 'date';
                $rules[] = 'after_or_equal:today';
                break;

            case 'past_date':
                $rules[] = 'date';
                $rules[] = 'before:today';
                break;

            case 'specifice_date_range':
                $rules[] = 'date';
                $rules[] = function ($attr, $value, $fail) {
                    $from = Carbon::now()->subYear();
                    $to   = Carbon::now()->addYear();

                    if (!Carbon::parse($value)->between($from, $to)) {
                        $fail('The date must be within the allowed range.');
                    }
                };
                break;
        }

        /* ---------------- Weekdays ---------------- */
        if ($config['allowMondayFriday'] ?? false) {
            $rules[] = function ($attr, $value, $fail) {
                $day = Carbon::parse($value)->dayOfWeek;
                if ($day === 0 || $day === 6) {
                    $fail('Only Monday to Friday is allowed.');
                }
            };
        }

        return $rules;
    }
}

if (!function_exists('getRuleSegmentation')) {
    function getRuleSegmentation(string $filedType, array $data): array
    {
        $defaultRules = [
            'single_line_text' => [
                'allowedSpaces' => 'allow_all_spaces',
                'caseSensitivity' => 'not_case_sensitive',
                'allowedCharacters' => 'allow_all_characters',
                'uniqueValueSelect' => false,
                'propertyShowRule' => true,
                'automaticRule' => false,
                'minNumberRule' => false,
                'minNumberRuleValue' => 0,
                'maxLimitRule' => false,
                'maxLimitRuleValue' => 100,
            ],

            'multiple_line_text' => [
                'allowedSpaces' => 'allow_all_spaces',
                'caseSensitivity' => 'not_case_sensitive',
                'allowedCharacters' => 'allow_all_characters',
                'uniqueValueSelect' => false,
                'propertyShowRule' => true,
                'automaticRule' => false,
                'minNumberRule' => false,
                'minNumberRuleValue' => 0,
                'maxLimitRule' => false,
                'maxLimitRuleValue' => 300,
            ],

            'number' => [
                'numberFormat' => 'formatted_number',
                'uniqueValueSelect' => false,
                'propertyShowRule' => true,
                'setMinimum' => false,
                'setMinimumValue' => 1,
                'setMaxLimit' => false,
                'setMaxLimitValue' => 10,
                'setMaxDecimal' => false,
                'setMaxDecimalValue' => 2,
            ],

            'phone_number' => [
                'uniqueValueSelect' => false,
                'propertyShowRule' => true,
                'setPhoneValidation' => true,
            ],

            'dropdown_select' => [
                'propertyShowRule' => true,
                'checkExists' => true,
            ],

            'dropdown_multiple_select' => [
                'propertyShowRule' => true,
                'checkMultipleExists' => true,
            ],

            'single_checkbox' => [
                'propertyShowRule' => true,
                'checkExists' => true,
            ],

            'multiple_checkbox' => [
                'propertyShowRule' => true,
                'checkMultipleExists' => true,
            ],

            'radio_select' => [
                'propertyShowRule' => true,
                'checkExists' => true,
            ],

            'datepicker' => [
                'propertyShowRule' => true,
                'allowDates' => 'any_date',
                'dateAppear' => 'date_only',
                'allowMondayFriday' => false,
            ],

            'datetime_picker' => [
                'propertyShowRule' => true,
                'allowDates' => 'any_date',
                'dateAppear' => 'date_with_relative_time',
                'allowMondayFriday' => false,
            ],
        ];

        $rules = $defaultRules[$filedType] ?? [];
        $finalRules = [];
        foreach ($rules as $key => $rule) {
            $finalRules[$key] = isset($data[$key]) ? $data[$key] : $rule;
        }
        return $finalRules;
    }
}
