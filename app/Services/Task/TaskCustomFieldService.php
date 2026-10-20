<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\Task\TaskCustomField;
use App\Models\Task\TaskCustomFieldValue;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin-defined task fields and their values. A field with values keeps its
 * type and company, cannot lose options in use and can only be deactivated;
 * deactivated fields still show their existing values on tasks.
 */
final class TaskCustomFieldService
{
    public function __construct(protected TaskActivityService $activityService) {}

    public function getAllTaskCustomField(array $data): LengthAwarePaginator
    {
        return TaskCustomField::with(['company:id,name', 'createdBy:id,name,image,email', 'updatedBy:id,name,image,email'])
            ->withCount('values')
            ->dataFilter($data)
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTaskCustomField(array $data): TaskCustomField
    {
        $this->assertCompanyAllowed($data['company_id'] ?? null);
        $this->assertUniqueName($data['name'], $data['company_id'] ?? null);

        $field = TaskCustomField::create([
            ...$this->clean($data),
            'display_order' => (int) TaskCustomField::withoutGlobalScopes()->max('display_order') + 1,
        ]);

        return $this->loadData($field);
    }

    public function showTaskCustomField(TaskCustomField $field): TaskCustomField
    {
        return $this->loadData($field);
    }

    public function updateTaskCustomField(array $data, TaskCustomField $field): TaskCustomField
    {
        $this->assertCompanyAllowed($field->company_id);
        $companyId = array_key_exists('company_id', $data) ? $data['company_id'] : $field->company_id;
        $this->assertCompanyAllowed($companyId);
        $this->assertUniqueName($data['name'] ?? $field->name, $companyId, $field->id);

        $data = $this->clean([...$field->only(['type', 'options']), ...$data]);
        $values = $field->values();
        if ($values->exists()) {
            if ($data['type'] !== $field->type) {
                throw ValidationException::withMessages(['type' => 'Tasks already have values for this field, so its type cannot change.']);
            }
            if ($companyId !== $field->company_id) {
                throw ValidationException::withMessages(['company_id' => 'Tasks already have values for this field, so its company cannot change.']);
            }
            if ($field->type === TaskCustomField::TYPE_SELECT) {
                $removed = array_diff($field->options ?? [], $data['options'] ?? []);
                $inUse = $removed ? $field->values()->whereIn('value', $removed)->distinct()->pluck('value')->all() : [];
                if ($inUse) {
                    throw ValidationException::withMessages(['options' => 'These options are used by tasks: '.implode(', ', $inUse).'.']);
                }
            }
        }

        $field->update($data);

        return $this->loadData($field);
    }

    public function destroyTaskCustomField(TaskCustomField $field): bool
    {
        $this->assertCompanyAllowed($field->company_id);
        if ($field->values()->exists()) {
            throw new ApiException('Tasks have values for this field. Deactivate it instead.', 422);
        }

        return $field->delete();
    }

    /**
     * Fields on a task: active fields for its company, plus inactive ones
     * that still hold a value. Reading a task never depends on the reader's
     * company scope; task access already covers it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function fieldsForTask(Task $task): Collection
    {
        $values = TaskCustomFieldValue::where('task_id', $task->id)->pluck('value', 'task_custom_field_id');

        return TaskCustomField::withoutGlobalScope('company')
            ->availableFor($task->company_id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $values->keys()))
            ->orderBy('display_order')
            ->orderBy('name')
            ->get()
            ->map(fn (TaskCustomField $field) => [
                'id' => $field->id,
                'name' => $field->name,
                'type' => $field->type,
                'options' => $field->options ?? [],
                'help_text' => $field->help_text,
                'is_active' => $field->is_active,
                'value' => $this->present($field, $values[$field->id] ?? null),
            ]);
    }

    /**
     * Set or clear several values at once. Each change is recorded on the task.
     *
     * @param  array<int|string, mixed>  $values  field ID => value (null or "" clears it)
     */
    public function updateTaskValues(Task $task, array $values): Collection
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before changing it.', 422);
        }
        if (! $task->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this task.', 403);
        }

        $fields = TaskCustomField::withoutGlobalScope('company')
            ->availableFor($task->company_id)
            ->whereIn('id', array_keys($values))
            ->get()
            ->keyBy('id');

        $normalized = [];
        foreach ($values as $fieldId => $value) {
            $field = $fields->get((int) $fieldId);
            if (! $field) {
                throw ValidationException::withMessages(["values.{$fieldId}" => 'This field does not apply to the task.']);
            }
            $normalized[$field->id] = $this->normalize($field, $value, "values.{$fieldId}");
        }

        DB::transaction(function () use ($task, $fields, $normalized) {
            $current = TaskCustomFieldValue::where('task_id', $task->id)
                ->whereIn('task_custom_field_id', array_keys($normalized))
                ->lockForUpdate()
                ->get()
                ->keyBy('task_custom_field_id');

            foreach ($normalized as $fieldId => $value) {
                $field = $fields[$fieldId];
                $before = $current->get($fieldId)?->value;
                if ($before === $value) {
                    continue;
                }
                if ($value !== null && ! $field->is_active) {
                    throw ValidationException::withMessages(["values.{$fieldId}" => "{$field->name} is no longer in use; it can only be cleared."]);
                }

                if ($value === null) {
                    TaskCustomFieldValue::where('task_id', $task->id)->where('task_custom_field_id', $fieldId)->delete();
                } else {
                    TaskCustomFieldValue::updateOrCreate(
                        ['task_id' => $task->id, 'task_custom_field_id' => $fieldId],
                        ['value' => $value, 'updated_by' => auth('api')->id()],
                    );
                }

                $this->activityService->record($task, 'custom_field_changed', ['custom_field' => [
                    'id' => $field->id,
                    'name' => $field->name,
                    'from' => $field->display($before),
                    'to' => $field->display($value),
                ]]);
            }
        });

        return $this->fieldsForTask($task);
    }

    /**
     * Copy a task's values to another task, e.g. a duplicate.
     */
    public function copyValues(Task $from, Task $to): void
    {
        TaskCustomFieldValue::where('task_id', $from->id)->get()->each(fn (TaskCustomFieldValue $value) => TaskCustomFieldValue::create([
            'task_id' => $to->id,
            'task_custom_field_id' => $value->task_custom_field_id,
            'value' => $value->value,
            'updated_by' => auth('api')->id(),
        ]));
    }

    public function getAllActiveTaskCustomField(array $data): Collection
    {
        return TaskCustomField::withoutGlobalScope('company')
            ->active()
            ->availableFor(isset($data['company_id']) ? (int) $data['company_id'] : null)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'company_id', 'name', 'type', 'options']);
    }

    /**
     * Validate a value for its field and turn it into the stored string.
     */
    private function normalize(TaskCustomField $field, mixed $value, string $key): ?string
    {
        if ($value === null || $value === '' || (is_array($value) && ! $value)) {
            return null;
        }

        $fail = fn (string $message) => throw ValidationException::withMessages([$key => $message]);

        return match ($field->type) {
            TaskCustomField::TYPE_TEXT => is_scalar($value) && mb_strlen(trim((string) $value)) <= 1000
                ? (trim((string) $value) === '' ? null : trim((string) $value))
                : $fail("{$field->name} must be text of at most 1000 characters."),
            TaskCustomField::TYPE_NUMBER => is_numeric($value) && abs((float) $value) < 1e15
                ? (string) (0 + $value)
                : $fail("{$field->name} must be a number."),
            TaskCustomField::TYPE_DATE => is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                ? $value
                : $fail("{$field->name} must be a date (YYYY-MM-DD)."),
            TaskCustomField::TYPE_SELECT => is_string($value) && in_array($value, $field->options ?? [], true)
                ? $value
                : $fail("Choose one of the options for {$field->name}."),
            TaskCustomField::TYPE_CHECKBOX => in_array($value, [true, false, 1, 0, '1', '0', 'true', 'false'], true)
                ? (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0')
                : $fail("{$field->name} must be yes or no."),
            default => $fail('Unknown field type.'),
        };
    }

    private function present(TaskCustomField $field, ?string $value): mixed
    {
        return match (true) {
            $value === null => null,
            $field->type === TaskCustomField::TYPE_NUMBER => 0 + $value,
            $field->type === TaskCustomField::TYPE_CHECKBOX => $value === '1',
            default => $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        if (array_key_exists('options', $data)) {
            $data['options'] = ($data['type'] ?? null) === TaskCustomField::TYPE_SELECT
                ? array_values(array_unique(array_filter(array_map(fn ($option) => trim((string) $option), $data['options'] ?? []), 'strlen')))
                : null;
        }
        if (($data['type'] ?? null) === TaskCustomField::TYPE_SELECT && empty($data['options'])) {
            throw ValidationException::withMessages(['options' => 'Add at least one option.']);
        }

        return $data;
    }

    private function assertUniqueName(string $name, ?int $companyId, ?int $ignoreId = null): void
    {
        $taken = TaskCustomField::withoutGlobalScopes()
            ->where('name', $name)
            ->where(fn ($query) => $companyId === null ? $query->whereNull('company_id') : $query->where('company_id', $companyId))
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'A field with this name already exists.']);
        }
    }

    /**
     * Shared fields need access to every company; company fields need that company.
     */
    private function assertCompanyAllowed(?int $companyId): void
    {
        $user = auth('api')->user();
        if ($companyId === null) {
            if (! $user->check('all.company.access')) {
                throw new ApiException('Only users with access to all companies can manage fields shared by every company.', 403);
            }

            return;
        }

        isCompanyAccessible($companyId, $user);
    }

    private function loadData(TaskCustomField $field): TaskCustomField
    {
        return $field->load(['company:id,name', 'createdBy:id,name,image,email', 'updatedBy:id,name,image,email'])->loadCount('values');
    }
}
