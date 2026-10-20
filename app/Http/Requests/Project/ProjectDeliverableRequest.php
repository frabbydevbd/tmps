<?php

namespace App\Http\Requests\Project;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectDeliverableRequest extends FormRequest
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
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => 'nullable|string|max:5000',
            'milestone_id' => ['nullable', 'integer', Rule::exists('project_milestones', 'id')],
            'owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'due_date' => 'nullable|date_format:Y-m-d',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'milestone_id' => 'milestone',
            'owner_id' => 'owner',
            'due_date' => 'due date',
        ];
    }
}
