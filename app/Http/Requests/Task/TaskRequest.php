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
        $onCreate = fn (array $rules) => [Rule::prohibitedIf($this->isUpdate()), ...$rules];
        $presence = $this->isUpdate() ? 'sometimes' : 'required';

        return [
            'title' => [$presence, 'string', 'max:255'],
            'description' => 'nullable|string|max:20000',
            'acceptance_criteria' => 'nullable|string|max:10000',
            // Organization comes from the people on the task; a company is only
            // chosen when nobody involved has one. It cannot change afterwards.
            'company_id' => $onCreate(['nullable', 'integer', 'exists:companies,id']),
            'branch_id' => 'prohibited',
            'department_id' => 'prohibited',
            'team_id' => 'prohibited',
            'parent_id' => 'nullable|integer|exists:tasks,id',
            'project_id' => 'nullable|integer|exists:projects,id',
            'milestone_id' => 'nullable|integer|exists:project_milestones,id',
            'priority' => ['sometimes', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'reviewer_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'member_ids' => 'nullable|array|max:50',
            'member_ids.*' => [...$employeeRule, Rule::notIn(array_filter([$this->assignee_id]))],
            'follower_ids' => 'nullable|array|max:100',
            'follower_ids.*' => $employeeRule,
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'string|max:50|distinct:ignore_case',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => ['nullable', 'date_format:Y-m-d', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'story_points' => 'nullable|integer|min:0|max:'.Task::MAX_STORY_POINTS,
            'template_id' => $onCreate(['nullable', 'integer']),
            'request_id' => $onCreate(['nullable', 'string', 'max:64']),
            'checklist' => $onCreate(['nullable', 'array', 'max:50']),
            'checklist.*' => 'required|string|max:500',
            'subtasks' => $onCreate(['nullable', 'array', 'max:20']),
            'subtasks.*.title' => 'required|string|max:255',
            'subtasks.*.priority' => ['nullable', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'subtasks.*.estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'subtasks.*.due_date' => 'nullable|date_format:Y-m-d',
            'subtasks.*.assignee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'lock_version' => [Rule::requiredIf($this->isUpdate()), 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_id' => 'company',
            'parent_id' => 'parent task',
            'project_id' => 'project',
            'milestone_id' => 'milestone',
            'assignee_id' => 'assignee',
            'reviewer_id' => 'reviewer',
            'member_ids.*' => 'supporting member',
            'follower_ids.*' => 'follower',
            'estimate_minutes' => 'estimate',
            'story_points' => 'story points',
            'checklist.*' => 'checklist item',
            'subtasks.*.title' => 'subtask title',
            'subtasks.*.due_date' => 'subtask due date',
            'subtasks.*.assignee_id' => 'subtask assignee',
        ];
    }

    private function isUpdate(): bool
    {
        return $this->isMethod('PUT') || $this->isMethod('PATCH');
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
