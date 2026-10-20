<?php

namespace App\Services\Setting;

use App\Models\Setting\IntegrationSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;

/**
 * Integration credentials saved from the portal, applied over the config
 * paths listed in config/integrations.php. A saved value wins over .env; a
 * field without one keeps the .env value. Bound as a singleton, so each
 * process remembers the .env values it started with.
 */
final class IntegrationSettingService
{
    public const CACHE_KEY = 'integration_settings';

    /**
     * Config values as they were before any saved setting was applied.
     *
     * @var array<string, mixed>|null
     */
    private ?array $defaults = null;

    private ?string $appliedHash = null;

    /**
     * Put the saved values into config. Runs on boot and before each queued
     * job, so long-running workers pick up changes too.
     */
    public function apply(): void
    {
        try {
            $stored = $this->storedValues();
        } catch (QueryException|PDOException) {
            // Not migrated yet or no database: keep the .env values.
            return;
        }

        $this->defaults ??= $this->snapshotDefaults();

        $resolved = [];
        foreach ($this->fields() as $key => $field) {
            $resolved[$field['config']] = array_key_exists($key, $stored)
                ? $this->cast($field, $stored[$key])
                : $this->defaults[$field['config']];
        }

        $hash = md5(serialize($resolved));
        if ($hash === $this->appliedHash) {
            return;
        }

        config($resolved);
        $this->forgetResolvedClients();
        $this->appliedHash = $hash;
    }

    /**
     * Every integration with its fields, current values and where they come from.
     * Secret values never leave the server; only a short hint does.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllIntegrations(): array
    {
        $this->apply();
        $rows = IntegrationSetting::with('updatedBy:id,name')->get()->keyBy('key');

        return collect(config('integrations'))
            ->map(fn (array $group, string $groupKey) => $this->describeGroup($groupKey, $group, $rows))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function showIntegration(string $groupKey): array
    {
        $this->apply();
        $rows = IntegrationSetting::with('updatedBy:id,name')
            ->where('key', 'like', "{$groupKey}.%")
            ->get()
            ->keyBy('key');

        return $this->describeGroup($groupKey, config("integrations.{$groupKey}"), $rows);
    }

    /**
     * Save the given fields of one integration. An empty value sends a field
     * back to its .env value, except for secrets, where it keeps the saved
     * secret; fields listed in $clear go back to .env either way.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $clear
     * @return array<string, mixed>
     */
    public function updateIntegration(string $groupKey, array $values, array $clear = []): array
    {
        $fields = config("integrations.{$groupKey}.fields");

        DB::transaction(function () use ($groupKey, $fields, $values, $clear) {
            foreach ($values as $fieldKey => $value) {
                $field = $fields[$fieldKey];
                $settingKey = "{$groupKey}.{$fieldKey}";
                $normalized = $this->normalize($field, $value);

                if ($normalized === null) {
                    if (empty($field['secret'])) {
                        IntegrationSetting::where('key', $settingKey)->delete();
                    }

                    continue;
                }

                IntegrationSetting::updateOrCreate(['key' => $settingKey], ['value' => $normalized]);
            }

            if ($clear !== []) {
                IntegrationSetting::whereIn('key', array_map(fn (string $fieldKey) => "{$groupKey}.{$fieldKey}", $clear))->delete();
            }
        });

        cache()->forget(self::CACHE_KEY);
        $this->apply();

        return $this->showIntegration($groupKey);
    }

    /**
     * Saved values keyed "<group>.<field>", still encrypted, so the cache
     * never holds plain-text secrets.
     *
     * @return array<string, string>
     */
    private function storedValues(): array
    {
        $encrypted = cache()->rememberForever(
            self::CACHE_KEY,
            fn () => IntegrationSetting::query()->toBase()->whereNotNull('value')->pluck('value', 'key')->all()
        );

        $values = [];
        foreach ($encrypted as $key => $value) {
            try {
                $values[$key] = Crypt::decryptString($value);
            } catch (DecryptException) {
                // Saved with a different APP_KEY: ignore it and fall back to .env.
                continue;
            }
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotDefaults(): array
    {
        $defaults = [];
        foreach ($this->fields() as $field) {
            $defaults[$field['config']] = config($field['config']);
        }

        return $defaults;
    }

    /**
     * Every field of every integration, keyed "<group>.<field>".
     *
     * @return array<string, array<string, mixed>>
     */
    private function fields(): array
    {
        $fields = [];
        foreach (config('integrations', []) as $groupKey => $group) {
            foreach ($group['fields'] as $fieldKey => $field) {
                $fields["{$groupKey}.{$fieldKey}"] = $field;
            }
        }

        return $fields;
    }

    /**
     * Drop mailers and log channels built with the old values.
     */
    private function forgetResolvedClients(): void
    {
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }

        if (app()->resolved('log')) {
            Log::forgetChannel('slack');
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function cast(array $field, string $value): mixed
    {
        return match ($field['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'number' => (int) $value,
            default => $value,
        };
    }

    /**
     * The string to store for a submitted value, or null when it is empty.
     *
     * @param  array<string, mixed>  $field
     */
    private function normalize(array $field, mixed $value): ?string
    {
        if ($field['type'] === 'boolean') {
            return $value === null ? null : (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0');
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  Collection<string, IntegrationSetting>  $rows
     * @return array<string, mixed>
     */
    private function describeGroup(string $groupKey, array $group, $rows): array
    {
        $rows = $rows->filter(fn (IntegrationSetting $row, string $key) => str_starts_with($key, "{$groupKey}."));
        $fields = [];
        foreach ($group['fields'] as $fieldKey => $field) {
            $value = config($field['config']);
            $isSecret = ! empty($field['secret']);
            $source = $rows->has("{$groupKey}.{$fieldKey}")
                ? 'settings'
                : (filled($this->defaults[$field['config']] ?? null) ? 'env' : 'none');

            $fields[] = [
                'key' => $fieldKey,
                'label' => $field['label'],
                'type' => $field['type'],
                'secret' => $isSecret,
                'help' => $field['help'] ?? null,
                'placeholder' => $field['placeholder'] ?? null,
                'options' => collect($field['options'] ?? [])
                    ->map(fn (string $title, string $value) => ['value' => $value, 'title' => $title])
                    ->values()
                    ->all(),
                'source' => $source,
                'env_set' => filled($this->defaults[$field['config']] ?? null),
                'is_set' => filled($value),
                'value' => $isSecret ? null : $value,
                'hint' => $isSecret && filled($value) ? $this->hint($fieldKey, (string) $value) : null,
            ];
        }

        $requiredFilled = collect($group['required'] ?? [])
            ->filter(fn (string $fieldKey) => filled(config($group['fields'][$fieldKey]['config'])))
            ->count();
        $requiredCount = count($group['required'] ?? []);

        $latest = $rows->sortByDesc('updated_at')->first();
        $offWhen = $group['off_when'] ?? null;
        $isOff = $offWhen && config($group['fields'][$offWhen['field']]['config']) === $offWhen['value'];

        return [
            'key' => $groupKey,
            'label' => $group['label'],
            'description' => $group['description'] ?? null,
            'icon' => $group['icon'] ?? 'tabler-plug',
            'testable' => filled($group['test'] ?? null),
            'status' => match (true) {
                $isOff => 'off',
                $requiredFilled === $requiredCount => 'configured',
                $requiredFilled > 0 => 'incomplete',
                default => 'not_configured',
            },
            'notice' => $isOff ? $offWhen['message'] : null,
            'missing' => collect($group['required'] ?? [])
                ->reject(fn (string $fieldKey) => filled(config($group['fields'][$fieldKey]['config'])))
                ->map(fn (string $fieldKey) => $group['fields'][$fieldKey]['label'])
                ->values()
                ->all(),
            'saved_fields' => $rows->count(),
            'updated_at' => $latest?->updated_at,
            'updated_by' => $latest?->updatedBy ? Arr::only($latest->updatedBy->toArray(), ['id', 'name']) : null,
            'fields' => $fields,
        ];
    }

    /**
     * Enough of a secret to recognise it: the service account email for a
     * Google key, otherwise its last four characters.
     */
    private function hint(string $fieldKey, string $value): string
    {
        if ($fieldKey === 'credentials') {
            $json = is_file($value) ? (string) file_get_contents($value) : $value;
            $clientEmail = json_decode($json, true)['client_email'] ?? null;

            return is_string($clientEmail) ? $clientEmail : 'Key saved';
        }

        return strlen($value) > 8 ? '•••• '.substr($value, -4) : '••••••••';
    }
}
