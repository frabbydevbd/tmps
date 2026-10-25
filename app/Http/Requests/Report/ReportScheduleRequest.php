<?php

namespace App\Http\Requests\Report;

use App\Models\Report\ReportSchedule;
use App\Services\Report\ReportService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Pausing or resuming sends only is_active; anything else is the full schedule.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $full = $this->isMethod('post') || $this->has('name') ? 'required' : 'sometimes';

        return [
            'name' => [$full, 'string', 'max:100'],
            'report' => [$full, Rule::in(ReportService::REPORTS)],
            'period' => [$full, Rule::in(array_keys(ReportSchedule::PERIODS))],
            'frequency' => [$full, Rule::in(ReportSchedule::FREQUENCIES)],
            'weekday' => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:0,6'],
            'month_day' => ['nullable', 'required_if:frequency,monthly', 'integer', 'between:1,28'],
            'send_time' => [$full, 'date_format:H:i'],
            'timezone' => [$full, 'timezone:all'],
            'filters' => ['nullable', 'array:project_id,company_id,group_by,is_billable'],
            'filters.project_id' => 'nullable|integer',
            'filters.company_id' => 'nullable|integer',
            'filters.group_by' => ['nullable', Rule::in(['employee', 'project', 'task', 'day'])],
            'filters.is_billable' => 'nullable|boolean',
            'is_active' => 'sometimes|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'weekday.required_if' => 'Choose the day of the week.',
            'month_day.required_if' => 'Choose the day of the month (1–28).',
        ];
    }
}
