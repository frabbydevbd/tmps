<?php

namespace App\Http\Requests\Meeting;

use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingSeries;
use App\Services\Meeting\Conference\ConferenceManager;
use App\Services\Meeting\MeetingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingRequest extends FormRequest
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
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $sometimes = $isUpdate ? 'sometimes' : 'required';

        return [
            'title' => [$sometimes, 'string', 'max:255'],
            'type' => ['sometimes', 'string', Rule::in(array_keys(Meeting::TYPES))],
            'purpose' => 'nullable|string|max:5000',
            'objectives' => 'nullable|string|max:5000',
            'pre_reading' => 'nullable|string|max:5000',
            'notes' => [$isUpdate ? 'nullable' : 'prohibited', 'string', 'max:50000'],
            'company_id' => 'prohibited',
            'chair_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'location' => 'nullable|string|max:255',
            'online_url' => 'nullable|url|max:500',
            'conference_provider' => ['nullable', 'string', Rule::in(app(ConferenceManager::class)->keys()), function (string $attribute, mixed $value, \Closure $fail) {
                $current = $this->route('meeting')?->conference_provider;
                if ($value && $value !== $current && ! app(ConferenceManager::class)->isAvailable($value)) {
                    $fail(app(ConferenceManager::class)->get($value)->label().' is not set up yet. Ask an administrator to add its credentials, or paste a link instead.');
                }
            }],
            'visibility' => ['sometimes', 'string', Rule::in(array_keys(Meeting::VISIBILITIES))],
            ...self::scheduleRules($isUpdate),
            'scope' => ['sometimes', 'string', Rule::in([MeetingService::SCOPE_THIS, MeetingService::SCOPE_FOLLOWING, MeetingService::SCOPE_ALL])],
            'reason' => 'nullable|string|max:1000',
            // Ask people first; calendars and the call are set up once it is confirmed.
            'request' => [$isUpdate ? 'prohibited' : 'sometimes', 'boolean'],
            'lock_version' => [Rule::requiredIf($isUpdate), 'integer', 'min:0'],
        ];
    }

    /**
     * Who, when and how often; shared with the conflict preview.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function scheduleRules(bool $isUpdate = false): array
    {
        $sometimes = $isUpdate ? 'sometimes' : 'required';

        return [
            'organizer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')],
            'starts_at' => [$sometimes, 'date_format:Y-m-d H:i'],
            'ends_at' => [$sometimes, 'date_format:Y-m-d H:i'],
            'timezone' => [$sometimes, 'string', 'timezone:all'],
            'participants' => 'sometimes|array|max:300',
            'participants.*.employee_id' => ['required', 'integer', 'distinct', Rule::exists('employees', 'id')],
            'participants.*.is_required' => 'sometimes|boolean',
            'recurrence' => 'sometimes|nullable|array',
            'recurrence.frequency' => ['required_with:recurrence', 'string', Rule::in(MeetingSeries::FREQUENCIES)],
            'recurrence.interval' => 'sometimes|integer|min:1|max:12',
            'recurrence.weekdays' => 'sometimes|nullable|array|max:7',
            'recurrence.weekdays.*' => 'integer|between:1,7',
            'recurrence.end_type' => ['sometimes', 'string', Rule::in(MeetingSeries::END_TYPES)],
            'recurrence.end_date' => ['required_if:recurrence.end_type,until', 'nullable', 'date_format:Y-m-d', 'before:+2 years'],
            'recurrence.max_occurrences' => ['required_if:recurrence.end_type,count', 'nullable', 'integer', 'min:1', 'max:'.MeetingSeries::MAX_OCCURRENCES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'organizer_id' => 'organizer',
            'chair_id' => 'chair',
            'project_id' => 'project',
            'starts_at' => 'start',
            'ends_at' => 'end',
            'online_url' => 'online link',
            'conference_provider' => 'video call',
            'participants.*.employee_id' => 'participant',
            'recurrence.end_date' => 'series end date',
            'recurrence.max_occurrences' => 'number of meetings',
        ];
    }
}
