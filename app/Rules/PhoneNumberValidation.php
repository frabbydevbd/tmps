<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class PhoneNumberValidation implements Rule
{
    protected string $countryCode;

    public function __construct(string $countryCode = "BD")
    {
        $this->countryCode = $countryCode;
    }

    public function passes($attribute, $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return $this->isValidPhone($value);
    }

    public function message(): string
    {
        return 'The :attribute must be a valid phone number.';
    }

    private function isValidPhone(string $phone): bool
    {
        return phoneNumberCheck($phone, $this->countryCode);
    }
}
