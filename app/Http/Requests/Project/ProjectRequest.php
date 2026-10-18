<?php

namespace App\Http\Requests\Project;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends FormRequest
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
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'name' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:255'],
            'description' => 'nullable|string|max:20000',
            // Company, branch and department come from the manager.
            'company_id' => 'prohibited',
            'branch_id' => 'prohibited',
            'department_id' => 'prohibited',
            'manager_id' => [$isUpdate ? 'sometimes' : 'nullable', 'integer', Rule::exists('employees', 'id')],
            'member_ids' => 'nullable|array|max:100',
            'member_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')],
            'planned_start_date' => 'nullable|date_format:Y-m-d',
            'planned_end_date' => ['nullable', 'date_format:Y-m-d', ...($this->filled('planned_start_date') ? ['after_or_equal:planned_start_date'] : [])],
            'lock_version' => [Rule::requiredIf($isUpdate), 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'manager_id' => 'manager',
            'member_ids.*' => 'member',
            'planned_start_date' => 'planned start',
            'planned_end_date' => 'planned end',
        ];
    }
}
