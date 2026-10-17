<?php

namespace App\Http\Requests\Task;

use App\Models\Task\TaskStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskStatusRequest extends FormRequest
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
                'max:255',
                Rule::unique('task_statuses')->ignore($this->task_status),
            ],
            'category' => ['required', Rule::in(array_keys(TaskStatus::CATEGORIES))],
            'color' => ['nullable', 'string', 'max:20'],
            'description' => 'nullable|string',
            'is_default' => 'required|boolean',
            'is_active' => 'required|boolean',
            'next_status_ids' => 'nullable|array',
            'next_status_ids.*' => 'integer|distinct|exists:task_statuses,id',
        ];
    }
}
