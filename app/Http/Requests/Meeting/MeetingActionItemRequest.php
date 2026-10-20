<?php

namespace App\Http\Requests\Meeting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingActionItemRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. Converting accepts
     * the same fields to override the item's values on the new task.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') && ! $this->routeIs('meeting.action-item.convert', 'meeting.action-item.convert-all') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:500'],
            'assignee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'due_date' => 'nullable|date_format:Y-m-d',
            'priority' => 'sometimes|nullable|integer|between:1,4',
            // Only when converting: the project the new task goes into (null for none).
            'project_id' => 'sometimes|nullable|integer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['assignee_id' => 'assignee', 'due_date' => 'due date', 'project_id' => 'project'];
    }
}
