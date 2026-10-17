<?php

namespace App\Http\Requests\Task;

use App\Models\Task\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskRequest extends FormRequest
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
        $employeeRule = ['integer', 'distinct', Rule::exists('employees', 'id')];

        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'acceptance_criteria' => 'nullable|string|max:10000',
            'company_id' => 'required|integer|exists:companies,id',
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('company_id', $this->company_id)),
            ],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(fn ($query) => $query->where('company_id', $this->company_id)),
            ],
            'team_id' => [
                'nullable',
                'integer',
                Rule::exists('teams', 'id')->where(fn ($query) => $query
                    ->where('company_id', $this->company_id)
                    ->when($this->department_id, fn ($q) => $q->where('department_id', $this->department_id))),
            ],
            'parent_id' => 'nullable|integer|exists:tasks,id',
            'priority' => ['required', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'member_ids' => 'nullable|array|max:50',
            'member_ids.*' => [...$employeeRule, Rule::notIn(array_filter([$this->assignee_id]))],
            'follower_ids' => 'nullable|array|max:100',
            'follower_ids.*' => $employeeRule,
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'string|max:50|distinct:ignore_case',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'template_id' => ['nullable', 'integer', Rule::prohibitedIf($this->isUpdate())],
            'request_id' => ['nullable', 'string', 'max:64', Rule::prohibitedIf($this->isUpdate())],
            'checklist' => ['nullable', 'array', 'max:50', Rule::prohibitedIf($this->isUpdate())],
            'checklist.*' => 'required|string|max:500',
            'subtasks' => ['nullable', 'array', 'max:20', Rule::prohibitedIf($this->isUpdate())],
            'subtasks.*.title' => 'required|string|max:255',
            'subtasks.*.priority' => ['nullable', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'subtasks.*.estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'subtasks.*.due_date' => 'nullable|date_format:Y-m-d',
            'subtasks.*.assignee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'lock_version' => [Rule::requiredIf($this->isMethod('PUT') || $this->isMethod('PATCH')), 'integer', 'min:0'],
        ];
    }

    private function isUpdate(): bool
    {
        return $this->isMethod('PUT') || $this->isMethod('PATCH');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_id' => 'company',
            'branch_id' => 'branch',
            'department_id' => 'department',
            'team_id' => 'team',
            'parent_id' => 'parent task',
            'assignee_id' => 'assignee',
            'member_ids.*' => 'supporting member',
            'follower_ids.*' => 'follower',
            'estimate_minutes' => 'estimate',
            'checklist.*' => 'checklist item',
            'subtasks.*.title' => 'subtask title',
            'subtasks.*.due_date' => 'subtask due date',
            'subtasks.*.assignee_id' => 'subtask assignee',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'member_ids.*.not_in' => 'The primary assignee cannot also be a supporting member.',
        ];
    }
}
