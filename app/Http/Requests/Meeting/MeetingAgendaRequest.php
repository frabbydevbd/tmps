<?php

namespace App\Http\Requests\Meeting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingAgendaRequest extends FormRequest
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
            'items' => 'present|array|max:50',
            'items.*.id' => 'sometimes|nullable|integer',
            'items.*.title' => 'required|string|max:255',
            'items.*.description' => 'nullable|string|max:5000',
            'items.*.owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'items.*.duration_minutes' => 'nullable|integer|min:1|max:600',
            // The agenda version the editor started from; a newer one on the server refuses the save.
            'base_version' => 'nullable|integer|min:0',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.title' => 'agenda item',
            'items.*.owner_id' => 'owner',
            'items.*.duration_minutes' => 'minutes',
        ];
    }
}
