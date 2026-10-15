<?php

namespace App\Http\Requests\Employee\Employee;

use App\Rules\Base64ImageValidation;
use App\Rules\PhoneNumberValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation()
    {
        [$number,,, $countryCode] = phoneNumberGetWithCode($this->number, $this->country_code);
        $this->merge([
            'number' => $number ?? $this->number,
            'country_code' => $countryCode,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => 'required|unique:employees,code',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => [
                Rule::requiredIf($this->boolean('is_auth')),
                'nullable',
                'email',
                'unique:employees,email'
            ],

            'country_code' => 'nullable|string|max:15',
            'number' => [
                'nullable',
                new PhoneNumberValidation($this->country_code)
            ],
            'image' => ['nullable', new Base64ImageValidation(512)],
            'joining_at' => 'required|date',
            'is_active' => 'required|boolean',
            'is_auth' => 'required|boolean',
            'role_id' => [
                Rule::requiredIf($this->boolean('is_auth')),
                'nullable',
                'integer',
                'exists:roles,id',
            ],
            'branch_id' => 'nullable|array',
            'branch_id.*' => 'nullable|integer|exists:branches,id',
            'company_id' => 'nullable|array',
            'company_id.*' => 'nullable|integer|exists:companies,id',
        ];
    }
}
