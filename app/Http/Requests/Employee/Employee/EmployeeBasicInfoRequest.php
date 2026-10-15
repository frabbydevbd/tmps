<?php

namespace App\Http\Requests\Employee\Employee;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeBasicInfoRequest extends FormRequest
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
        $this->merge([
            'is_active' => $this->status == 1 ? true : false,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => 'required|unique:employees,code,' . $this->employee,
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'gender_id' => 'required|integer|exists:genders,id',
            'date_of_birth' => 'nullable|date',
            'status' => 'required|integer|in:1,2',
            'is_active' => 'required|boolean',
        ];
    }
}
