<?php

namespace App\Http\Requests\Organization;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class DepartmentRequest extends FormRequest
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
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('company_id', $this->company_id)),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->department),
            ],
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments')
                    ->where(fn ($query) => $query->where('company_id', $this->company_id))
                    ->ignore($this->department),
            ],
            'remark' => 'nullable|string|max:255',
            'is_active' => 'required|boolean',
        ];
    }
}
