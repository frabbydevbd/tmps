<?php

namespace App\Http\Requests\Workload;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeCapacityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $capacity = $this->route('capacity');
        $employeeId = $this->route('employee')?->id ?? $capacity?->employee_id;

        return [
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('employee_capacities', 'effective_from')
                    ->where('employee_id', $employeeId)
                    ->ignore($capacity?->id),
            ],
            'daily_minutes' => 'required|integer|min:0|max:1440',
            'working_days' => 'required|array|min:1|max:7',
            'working_days.*' => 'integer|distinct|between:1,7',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'effective_from.unique' => 'This person already has a capacity starting on this date.',
        ];
    }
}
