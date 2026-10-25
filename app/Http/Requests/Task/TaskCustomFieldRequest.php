<?php

namespace App\Http\Requests\Task;

use App\Models\Task\TaskCustomField;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskCustomFieldRequest extends FormRequest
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
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:60'],
            'type' => [$presence, Rule::in(array_keys(TaskCustomField::TYPES))],
            'company_id' => 'nullable|integer|exists:companies,id',
            'options' => 'nullable|array|max:'.TaskCustomField::MAX_OPTIONS,
            'options.*' => 'nullable|string|max:60|distinct:ignore_case',
            'help_text' => 'nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_id' => 'company',
            'options.*' => 'option',
            'help_text' => 'help text',
        ];
    }
}
