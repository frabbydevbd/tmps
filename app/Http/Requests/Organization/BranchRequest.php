<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_id' => 'required|exists:companies,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('branches')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->branch),
            ],
            'code' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('branches')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->branch),
            ],
            'address_line_one' => 'required|string|max:255',
            'address_line_two' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'is_head_office' => 'required|boolean',
            'is_active' => 'required|boolean',
        ];
    }
}
