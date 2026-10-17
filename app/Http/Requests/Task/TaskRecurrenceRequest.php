<?php

namespace App\Http\Requests\Task;

use App\Models\Task\TaskRecurrence;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskRecurrenceRequest extends FormRequest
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
            'frequency' => ['required', Rule::in(TaskRecurrence::FREQUENCIES)],
            'interval' => 'required|integer|min:1|max:99',
            'weekdays' => 'required_if:frequency,weekly|nullable|array|min:1|max:7',
            'weekdays.*' => 'integer|between:1,7|distinct',
            'month_day' => 'nullable|integer|between:1,31',
            'timezone' => 'required|timezone:all',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_type' => ['required', Rule::in(TaskRecurrence::END_TYPES)],
            'end_date' => 'required_if:end_type,until|nullable|date_format:Y-m-d',
            'max_occurrences' => 'required_if:end_type,count|nullable|integer|min:2|max:1000',
            'generate_when' => ['required', Rule::in(TaskRecurrence::GENERATE_WHEN)],
            'lead_days' => 'nullable|integer|min:0|max:30',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'weekdays.required_if' => 'Pick at least one weekday.',
            'end_date.required_if' => 'Pick the date the series ends on.',
            'max_occurrences.required_if' => 'Enter how many times the task should repeat.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'max_occurrences' => 'number of occurrences',
            'generate_when' => 'generation mode',
            'lead_days' => 'days in advance',
        ];
    }
}
