<?php

namespace App\Http\Requests\MyWork;

use App\Services\MyWork\MyWorkService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MyWorkRequest extends FormRequest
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
            'involvement' => ['sometimes', Rule::in(MyWorkService::INVOLVEMENTS)],
            'group_by' => ['sometimes', Rule::in(MyWorkService::GROUPINGS)],
            'search_data' => 'nullable|string|max:100',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'timezone' => 'nullable|timezone:all',
            'upcoming_days' => 'nullable|integer|min:1|max:60',
            'past_days' => 'nullable|integer|min:1|max:90',
        ];
    }
}
