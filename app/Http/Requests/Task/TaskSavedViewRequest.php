<?php

namespace App\Http\Requests\Task;

use App\Models\Task\Task;
use App\Models\Task\TaskSavedView;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskSavedViewRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('task_saved_views')->where('user_id', auth('api')->id())->ignore($this->route('savedView')),
            ],
            'layout' => ['required', Rule::in(TaskSavedView::LAYOUTS)],
            'group_by' => ['nullable', Rule::in(array_keys(Task::GROUPABLE_COLUMNS))],
            'filters' => ['nullable', 'array:'.implode(',', TaskSavedView::FILTER_KEYS)],
            'filters.search_data' => 'nullable|string|max:255',
            'filters.involvement' => 'nullable|in:assigned,reviewing,created,supporting,following',
            'filters.archived' => 'nullable|in:with,only',
            'filters.sort_by' => ['nullable', Rule::in(Task::SORTABLE_COLUMNS)],
            'filters.sort_direction' => 'nullable|in:asc,desc',
            'filters.tag' => 'nullable|string|max:50',
            'filters.priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'filters.task_status_id' => 'nullable|integer',
            'filters.project_id' => 'nullable|integer',
            'filters.milestone_id' => 'nullable|integer',
            'filters.company_id' => 'nullable|integer',
            'filters.branch_id' => 'nullable|integer',
            'filters.department_id' => 'nullable|integer',
            'filters.team_id' => 'nullable|integer',
            'filters.unassigned' => 'nullable|boolean',
            'filters.blocked' => 'nullable|boolean',
            'filters.overdue' => 'nullable|boolean',
            'columns' => ['nullable', 'array', 'max:'.count(TaskSavedView::TABLE_COLUMNS)],
            'columns.*' => ['string', Rule::in(TaskSavedView::TABLE_COLUMNS)],
            'audience' => ['sometimes', 'nullable', Rule::in(TaskSavedView::AUDIENCES)],
            'audience_id' => ['nullable', 'required_with:audience', 'integer'],
        ];
    }
}
