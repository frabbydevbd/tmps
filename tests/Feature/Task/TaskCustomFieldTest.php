<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskCustomField;
use App\Models\Task\TaskCustomFieldValue;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->task = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
});

function customFieldPermissions(User $user, array $slugs): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function setCustomValues(Task $task, array $values)
{
    return test()->putJson(route('task.custom-field.update', $task->id), ['values' => $values]);
}

test('an admin defines fields for every company or for one company', function () {
    $this->postJson(route('task-custom-field.store'), [
        'name' => 'Platform',
        'type' => 'select',
        'options' => ['Web', ' Mobile ', 'API', ''],
        'help_text' => 'Where the work ships.',
    ])->assertCreated()
        ->assertJsonPath('data.options', ['Web', 'Mobile', 'API'])
        ->assertJsonPath('data.company_id', null)
        ->assertJsonPath('data.type_label', 'Dropdown');

    $this->postJson(route('task-custom-field.store'), ['name' => 'Budget code', 'type' => 'text', 'company_id' => $this->company->id])
        ->assertCreated();
    $this->postJson(route('task-custom-field.store'), ['name' => 'Platform', 'type' => 'text'])
        ->assertJsonValidationErrors(['name' => 'A field with this name already exists.']);
    $this->postJson(route('task-custom-field.store'), ['name' => 'Size', 'type' => 'select', 'options' => []])
        ->assertJsonValidationErrors('options');
    $this->postJson(route('task-custom-field.store'), ['name' => 'Odd', 'type' => 'colour'])->assertJsonValidationErrors('type');

    $this->getJson(route('task-custom-field.index'))->assertOk()->assertJsonCount(2, 'data');
});

test('a task shows the fields for its company and saves typed values', function () {
    $platform = TaskCustomField::factory()->select()->create(['name' => 'Platform']);
    $points = TaskCustomField::factory()->ofType('number')->create(['name' => 'Effort score']);
    $launch = TaskCustomField::factory()->ofType('date')->create(['name' => 'Go-live']);
    $billable = TaskCustomField::factory()->ofType('checkbox')->create(['name' => 'Billable']);
    TaskCustomField::factory()->create(['name' => 'Other company field', 'company_id' => Company::factory()->create()->id]);

    $this->getJson(route('task.show', $this->task->id))
        ->assertJsonCount(4, 'data.custom_fields')
        ->assertJsonPath('data.custom_fields.0.value', null);

    setCustomValues($this->task, [
        $platform->id => 'Mobile',
        $points->id => '12.50',
        $launch->id => '2026-12-01',
        $billable->id => true,
    ])->assertOk();

    $fields = collect($this->getJson(route('task.show', $this->task->id))->json('data.custom_fields'))->keyBy('name');
    expect($fields['Platform']['value'])->toBe('Mobile')
        ->and($fields['Effort score']['value'])->toBe(12.5)
        ->and($fields['Go-live']['value'])->toBe('2026-12-01')
        ->and($fields['Billable']['value'])->toBeTrue();

    $change = $this->task->activities()->where('event', 'custom_field_changed')->get()->firstWhere('changes.custom_field.name', 'Billable');
    expect($change->changes['custom_field'])->toMatchArray(['from' => null, 'to' => 'Yes']);
});

test('invalid values are rejected per field and blanks clear a value', function () {
    $platform = TaskCustomField::factory()->select()->create(['name' => 'Platform']);
    $score = TaskCustomField::factory()->ofType('number')->create(['name' => 'Score']);
    $launch = TaskCustomField::factory()->ofType('date')->create(['name' => 'Go-live']);
    $foreign = TaskCustomField::factory()->create(['company_id' => Company::factory()->create()->id]);

    setCustomValues($this->task, [$platform->id => 'Desktop'])->assertJsonValidationErrors("values.{$platform->id}");
    setCustomValues($this->task, [$score->id => 'lots'])->assertJsonValidationErrors("values.{$score->id}");
    setCustomValues($this->task, [$launch->id => '2026-02-31'])->assertJsonValidationErrors("values.{$launch->id}");
    setCustomValues($this->task, [$foreign->id => 'x'])->assertJsonValidationErrors("values.{$foreign->id}");

    setCustomValues($this->task, [$platform->id => 'Web'])->assertOk();
    setCustomValues($this->task, [$platform->id => ''])->assertOk();
    expect(TaskCustomFieldValue::count())->toBe(0);
});

test('a field in use keeps its type and options and can only be deactivated', function () {
    $platform = TaskCustomField::factory()->select()->create(['name' => 'Platform']);
    setCustomValues($this->task, [$platform->id => 'API'])->assertOk();

    $this->putJson(route('task-custom-field.update', $platform->id), ['type' => 'text'])->assertJsonValidationErrors('type');
    $this->putJson(route('task-custom-field.update', $platform->id), ['options' => ['Web', 'Mobile']])
        ->assertJsonValidationErrors(['options' => 'These options are used by tasks: API.']);
    $this->putJson(route('task-custom-field.update', $platform->id), ['options' => ['Web', 'API', 'Desktop']])->assertOk();
    $this->deleteJson(route('task-custom-field.destroy', $platform->id))->assertUnprocessable();

    $this->putJson(route('task-custom-field.update', $platform->id), ['is_active' => false])->assertOk();

    // The old value still shows, can be cleared, but cannot be changed.
    $this->getJson(route('task.show', $this->task->id))->assertJsonPath('data.custom_fields.0.value', 'API')
        ->assertJsonPath('data.custom_fields.0.is_active', false);
    setCustomValues($this->task, [$platform->id => 'Web'])->assertJsonValidationErrors("values.{$platform->id}");
    setCustomValues($this->task, [$platform->id => null])->assertOk();
    $this->getJson(route('task.show', $this->task->id))->assertJsonCount(0, 'data.custom_fields');

    $this->deleteJson(route('task-custom-field.destroy', $platform->id))->assertOk();
});

test('only people who manage the task change its values', function () {
    $field = TaskCustomField::factory()->create();
    $follower = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    customFieldPermissions($follower, ['task.access', 'task.edit']);
    $this->task->followers()->attach($follower->employee_id);
    Passport::actingAs($follower);

    $this->getJson(route('task.show', $this->task->id))->assertJsonCount(1, 'data.custom_fields');
    setCustomValues($this->task, [$field->id => 'x'])->assertForbidden();

    $this->task->update(['archived_at' => now()]);
    Passport::actingAs($this->user);
    setCustomValues($this->task, [$field->id => 'x'])->assertUnprocessable();
});

test('field administration needs its permission and the right company scope', function () {
    customFieldPermissions($this->user, ['task-custom-field.access', 'task-custom-field.create', 'task.access']);
    $other = Company::factory()->create();

    $this->postJson(route('task-custom-field.store'), ['name' => 'Shared', 'type' => 'text'])->assertForbidden();
    $this->postJson(route('task-custom-field.store'), ['name' => 'Elsewhere', 'type' => 'text', 'company_id' => $other->id])->assertForbidden();
    DB::table('user_company_scopes')->insert(['user_id' => $this->user->id, 'company_id' => $this->company->id]);
    cache()->flush();
    $this->postJson(route('task-custom-field.store'), ['name' => 'Ours', 'type' => 'text', 'company_id' => $this->company->id])->assertCreated();

    customFieldPermissions($this->user, ['task.access']);
    $this->getJson(route('task-custom-field.index'))->assertForbidden();
    $this->getJson(route('task-custom-field.active', ['company_id' => $this->company->id]))->assertOk()->assertJsonCount(1, 'data');
});

test('duplicating a task copies its custom values', function () {
    $field = TaskCustomField::factory()->create(['name' => 'Ticket']);
    setCustomValues($this->task, [$field->id => 'SUP-42'])->assertOk();

    $copyId = $this->postJson(route('task.duplicate', $this->task->id), [])->assertCreated()->json('data.id');

    $this->getJson(route('task.show', $copyId))->assertJsonPath('data.custom_fields.0.value', 'SUP-42');
});
