<?php

namespace App\Http\Requests\Meeting;

use App\Services\Meeting\MeetingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingCancelRequest extends FormRequest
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
            'scope' => ['sometimes', 'string', Rule::in([MeetingService::SCOPE_THIS, MeetingService::SCOPE_FOLLOWING, MeetingService::SCOPE_ALL])],
            'reason' => 'nullable|string|max:1000',
        ];
    }
}
