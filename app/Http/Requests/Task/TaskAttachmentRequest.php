<?php

namespace App\Http\Requests\Task;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TaskAttachmentRequest extends FormRequest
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
            'file' => [
                'required',
                'file',
                'max:'.config('tasks.attachments.max_kb'),
                'extensions:'.implode(',', config('tasks.attachments.extensions')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.extensions' => 'Attach documents, spreadsheets, slides, text, images, PDFs or ZIP files.',
            'file.max' => 'Files can be at most '.round(config('tasks.attachments.max_kb') / 1024).' MB.',
        ];
    }
}
