<?php

namespace App\Http\Requests\Organization;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class TeamRequest extends FormRequest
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
            'department_id' => [
                'nullable',
                Rule::exists('departments', 'id')->where(fn ($query) => $query->where('company_id', $this->company_id)),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('teams')
                    ->where(fn ($query) => $query
                        ->where('company_id', $this->company_id)
                        ->where('department_id', $this->department_id))
                    ->ignore($this->team),
            ],
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('teams')
                    ->where(fn ($query) => $query
                        ->where('company_id', $this->company_id)
                        ->where('department_id', $this->department_id))
                    ->ignore($this->team),
            ],
            'is_active' => 'required|boolean',
        ];
    }
}
