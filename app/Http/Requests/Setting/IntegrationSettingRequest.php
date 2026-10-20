<?php

namespace App\Http\Requests\Setting;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IntegrationSettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the fields defined for the integration in config/integrations.php
     * are accepted, each validated by its type.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fields = config("integrations.{$this->route('group')}.fields", []);

        $rules = [
            'values' => ['nullable', 'array:'.implode(',', array_keys($fields))],
            'clear' => ['nullable', 'array'],
            'clear.*' => ['string', Rule::in(array_keys($fields))],
        ];

        foreach ($fields as $fieldKey => $field) {
            $rules["values.{$fieldKey}"] = [
                'nullable',
                ...match ($field['type']) {
                    'boolean' => ['boolean'],
                    'number' => ['integer'],
                    'email' => ['email', 'max:255'],
                    'url' => ['url', 'max:2000'],
                    'select' => [Rule::in(array_keys($field['options'] ?? []))],
                    'textarea' => ['string', 'max:20000'],
                    default => ['string', 'max:2000'],
                },
                ...($field['rules'] ?? []),
            ];
        }

        if (isset($fields['credentials'])) {
            $rules['values.credentials'][] = $this->serviceAccountKey();
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect(config("integrations.{$this->route('group')}.fields", []))
            ->mapWithKeys(fn (array $field, string $fieldKey) => ["values.{$fieldKey}" => $field['label']])
            ->all();
    }

    /**
     * A Google service account key with a client email and a usable private key.
     */
    private function serviceAccountKey(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $key = json_decode((string) $value, true);

            if (! is_array($key) || blank($key['client_email'] ?? null) || blank($key['private_key'] ?? null)) {
                $fail('The :attribute must be a service account key file with client_email and private_key.');

                return;
            }

            if (openssl_pkey_get_private($key['private_key']) === false) {
                $fail('The private key in the :attribute could not be read. Paste the whole file again.');
            }
        };
    }
}
