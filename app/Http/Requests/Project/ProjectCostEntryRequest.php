<?php

namespace App\Http\Requests\Project;

use App\Models\Project\ProjectCostEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectCostEntryRequest extends FormRequest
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
            'category' => [$presence, Rule::in(array_keys(ProjectCostEntry::CATEGORIES))],
            'description' => [$presence, 'string', 'max:255'],
            'amount' => [$presence, 'numeric', 'gt:0', 'max:9999999999999'],
            'incurred_on' => [$presence, 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'incurred_on.before_or_equal' => 'Costs are recorded once they are incurred, not in advance.',
        ];
    }
}
