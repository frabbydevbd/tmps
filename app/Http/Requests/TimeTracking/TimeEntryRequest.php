<?php

namespace App\Http\Requests\TimeTracking;

use App\Models\TimeTracking\TimeEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TimeEntryRequest extends FormRequest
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
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'task_id' => "{$required}|integer|exists:tasks,id",
            'work_date' => "{$required}|date_format:Y-m-d|before_or_equal:today",
            'minutes' => "{$required}|integer|min:1|max:".TimeEntry::MAX_DAILY_MINUTES,
            'is_billable' => 'sometimes|boolean',
            'description' => 'nullable|string|max:500',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_date.before_or_equal' => 'Time cannot be logged for a future date.',
            'minutes.min' => 'Log at least one minute.',
        ];
    }
}
