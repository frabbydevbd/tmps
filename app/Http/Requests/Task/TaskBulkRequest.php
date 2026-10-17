<?php

namespace App\Http\Requests\Task;

use App\Models\Task\Task;
use App\Services\Task\TaskBulkService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskBulkRequest extends FormRequest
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
            'task_ids' => 'required|array|min:1|max:100',
            'task_ids.*' => 'integer|distinct',
            'action' => ['required', Rule::in(TaskBulkService::ACTIONS)],
            'task_status_id' => 'required_if:action,status|nullable|integer|exists:task_statuses,id',
            'priority' => ['required_if:action,priority', 'nullable', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'assignee_id' => 'present_if:action,assignee|nullable|integer|exists:employees,id',
            'due_date' => 'present_if:action,due_date|nullable|date_format:Y-m-d',
            'tags' => 'required_if:action,add_tags,remove_tags|nullable|array|max:20',
            'tags.*' => 'string|max:50',
            'reason' => 'nullable|string|max:1000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'task_ids' => 'selected tasks',
            'task_status_id' => 'status',
            'assignee_id' => 'assignee',
        ];
    }
}
