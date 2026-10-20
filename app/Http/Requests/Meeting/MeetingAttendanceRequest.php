<?php

namespace App\Http\Requests\Meeting;

use App\Models\Meeting\MeetingParticipant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingAttendanceRequest extends FormRequest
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
            'entries' => 'required|array|min:1|max:300',
            'entries.*.employee_id' => 'required|integer|distinct',
            'entries.*.attendance' => ['nullable', 'string', Rule::in(MeetingParticipant::ATTENDANCE)],
        ];
    }
}
