<?php

namespace App\Http\Requests\Organization;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class DesignationRequest extends FormRequest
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
                Rule::unique('designations')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->designation),
            ],
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('designations')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->designation),
            ],
            'is_active' => 'required|boolean',
        ];
    }
}
