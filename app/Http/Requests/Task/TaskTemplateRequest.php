<?php

namespace App\Http\Requests\Task;

use App\Models\Task\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskTemplateRequest extends FormRequest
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
        $priority = ['integer', Rule::in(array_keys(Task::PRIORITIES))];

        return [
            'company_id' => 'nullable|integer|exists:companies,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'task_title' => 'required|string|max:255',
            'task_description' => 'nullable|string|max:20000',
            'acceptance_criteria' => 'nullable|string|max:10000',
            'priority' => ['required', ...$priority],
            'estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'due_in_days' => 'nullable|integer|min:0|max:365',
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'string|max:50',
            'checklist' => 'nullable|array|max:50',
            'checklist.*' => 'required|string|max:500',
            'subtasks' => 'nullable|array|max:20',
            'subtasks.*.title' => 'required|string|max:255',
            'subtasks.*.priority' => ['nullable', ...$priority],
            'subtasks.*.estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'subtasks.*.due_in_days' => 'nullable|integer|min:0|max:365',
            'is_active' => 'required|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_id' => 'company',
            'task_title' => 'task title',
            'due_in_days' => 'due in days',
            'checklist.*' => 'checklist item',
            'subtasks.*.title' => 'subtask title',
        ];
    }
}
