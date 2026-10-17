<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskRecurrence;
use App\Models\Task\TaskStatus;
use App\Models\Task\TaskTag;
use App\Services\Task\TaskRecurrenceService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-02 08:00:00');
    Carbon::setTestNow('2026-11-02 08:00:00');

    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->assignee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->task = Task::factory()->create([
        'company_id' => $this->company->id,
        'title' => 'Weekly status report',
        'assignee_id' => $this->assignee->id,
        'start_date' => '2026-11-02',
        'due_date' => '2026-11-04',
    ]);
    $this->task->tags()->attach(TaskTag::create(['company_id' => $this->company->id, 'name' => 'reporting', 'color' => '#000'])->id);
    $this->task->checklistItems()->create(['title' => 'Collect numbers', 'is_completed' => true, 'display_order' => 1]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

function repeat(Task $task, array $overrides = [])
{
    return test()->putJson(route('task.recurrence.update', $task->id), [
        'frequency' => 'weekly',
        'interval' => 1,
        'weekdays' => [1],
        'timezone' => 'UTC',
        'end_type' => 'never',
        'generate_when' => 'schedule',
        ...$overrides,
    ]);
}

function travelTo(string $moment): void
{
    CarbonImmutable::setTestNow($moment);
    Carbon::setTestNow($moment);
}

function generate(): int
{
    return app(TaskRecurrenceService::class)->generateDue();
}

test('setting a rule turns the task into the first occurrence of a series', function () {
    repeat($this->task)
        ->assertOk()
        ->assertJsonPath('data.recurrence.summary', 'Every week on Mon')
        ->assertJsonPath('data.recurrence.next_occurrence_date', '2026-11-09')
        ->assertJsonPath('data.recurrence.occurrences_count', 1)
        ->assertJsonPath('data.occurrence_date', '2026-11-02')
        ->assertJsonPath('data.occurrences.0.id', $this->task->id);

    expect($this->task->activities()->where('event', 'recurrence_set')->value('changes'))
        ->toBe(['rule' => ['to' => 'Every week on Mon']]);
});

test('previewing a rule lists upcoming dates without saving', function () {
    $this->postJson(route('task.recurrence.preview', $this->task->id), [
        'frequency' => 'monthly', 'interval' => 1, 'month_day' => 31, 'timezone' => 'UTC',
        'end_type' => 'count', 'max_occurrences' => 3, 'generate_when' => 'schedule',
    ])->assertOk()
        ->assertJsonPath('data.summary', 'Every month on day 31, 3 times')
        ->assertJsonPath('data.dates', ['2026-11-30', '2026-12-31']);

    expect(TaskRecurrence::count())->toBe(0);
});

test('subtasks cannot repeat and rules are validated', function () {
    $child = Task::factory()->create(['company_id' => $this->company->id, 'parent_id' => $this->task->id]);

    repeat($child)->assertUnprocessable();
    repeat($this->task, ['weekdays' => [], 'timezone' => 'Mars/Base'])->assertUnprocessable()->assertJsonValidationErrors(['weekdays', 'timezone']);
    repeat($this->task, ['end_type' => 'until', 'end_date' => '2026-10-01'])->assertUnprocessable();
    repeat($this->task, ['end_type' => 'until'])->assertJsonPath('errors.end_date.0', 'Pick the date the series ends on.');
});

test('scheduled occurrences are created from the blueprint when their date arrives', function () {
    repeat($this->task)->assertOk();

    expect(generate())->toBe(0);

    travelTo('2026-11-09 00:30:00');
    expect(generate())->toBe(1);

    $occurrence = Task::whereDate('occurrence_date', '2026-11-09')->first();
    expect($occurrence->title)->toBe('Weekly status report')
        ->and($occurrence->task_status_id)->toBe($this->statuses['todo'])
        ->and($occurrence->assignee_id)->toBe($this->assignee->id)
        ->and($occurrence->start_date->toDateString())->toBe('2026-11-09')
        ->and($occurrence->due_date->toDateString())->toBe('2026-11-11')
        ->and($occurrence->origin_type)->toBe('recurrence')
        ->and($occurrence->tags()->pluck('name')->all())->toBe(['reporting'])
        ->and($occurrence->checklistItems()->first()->is_completed)->toBeFalse()
        ->and($occurrence->recurrence->next_occurrence_date->toDateString())->toBe('2026-11-16');
});

test('generation is idempotent and the database rejects duplicate occurrences', function () {
    repeat($this->task)->assertOk();
    travelTo('2026-11-09 10:00:00');

    generate();
    generate();
    Artisan::call('tasks:generate-recurring');

    expect(Task::whereDate('occurrence_date', '2026-11-09')->count())->toBe(1);

    $occurrence = Task::whereDate('occurrence_date', '2026-11-09')->first();
    expect(fn () => Task::withoutGlobalScopes()->create([
        'title' => 'Duplicate', 'company_id' => $this->company->id, 'task_status_id' => $this->statuses['todo'],
        'recurrence_id' => $occurrence->recurrence_id, 'occurrence_date' => '2026-11-09',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('missed occurrences are caught up and lead days create them early', function () {
    repeat($this->task, ['frequency' => 'daily', 'weekdays' => null, 'lead_days' => 2])->assertOk();

    travelTo('2026-11-05 09:00:00');
    expect(generate())->toBe(5);

    expect(Task::whereNotNull('occurrence_date')->orderBy('occurrence_date')->pluck('occurrence_date')->map->toDateString()->all())
        ->toBe(['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-07']);
});

test('today is evaluated in the series timezone', function () {
    repeat($this->task, ['timezone' => 'Asia/Dhaka'])->assertOk();
    $utcTask = Task::factory()->create(['company_id' => $this->company->id, 'start_date' => '2026-11-02']);
    repeat($utcTask)->assertOk();

    // 19:00 UTC on Sunday 8 Nov is already Monday 9 Nov 01:00 in Dhaka.
    travelTo('2026-11-08 19:00:00');
    expect(generate())->toBe(1)
        ->and(Task::whereDate('occurrence_date', '2026-11-09')->first()->recurrence->timezone)->toBe('Asia/Dhaka');
});

test('series stop after the configured number of occurrences', function () {
    repeat($this->task, ['frequency' => 'daily', 'weekdays' => null, 'end_type' => 'count', 'max_occurrences' => 3])->assertOk();

    travelTo('2026-11-20 09:00:00');
    expect(generate())->toBe(2)
        ->and(TaskRecurrence::first()->next_occurrence_date)->toBeNull();
});

test('completion mode creates the next occurrence only when the latest one closes', function () {
    repeat($this->task, ['generate_when' => 'completion'])->assertOk();

    travelTo('2026-11-20 09:00:00');
    expect(generate())->toBe(0);

    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses['done']])->assertOk();

    // 9 and 16 November passed while the task was open, so the next one is 23 November.
    $next = Task::whereNotNull('occurrence_date')->where('id', '!=', $this->task->id)->sole();
    expect($next->occurrence_date->toDateString())->toBe('2026-11-23');

    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses['in_progress'], 'reason' => 'Oops'])->assertOk();
    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses['done']])->assertOk();
    expect(Task::whereNotNull('occurrence_date')->count())->toBe(2);
});

test('stopping keeps existing occurrences and saving the rule again resumes', function () {
    repeat($this->task)->assertOk();
    travelTo('2026-11-09 09:00:00');
    generate();

    $this->deleteJson(route('task.recurrence.destroy', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.recurrence.is_active', false);

    travelTo('2026-11-30 09:00:00');
    expect(generate())->toBe(0)
        ->and(Task::whereNotNull('occurrence_date')->count())->toBe(2);

    repeat($this->task)->assertOk()->assertJsonPath('data.recurrence.next_occurrence_date', '2026-11-16');
    expect($this->task->activities()->pluck('event')->all())->toContain('recurrence_stopped', 'recurrence_updated');
});

test('inactive people are not copied and an archived blueprint pauses the series', function () {
    repeat($this->task)->assertOk();
    $this->assignee->update(['is_active' => false]);

    travelTo('2026-11-09 09:00:00');
    generate();
    expect(Task::whereDate('occurrence_date', '2026-11-09')->value('assignee_id'))->toBeNull();

    $this->task->update(['archived_at' => now()]);
    travelTo('2026-11-16 09:00:00');
    expect(generate())->toBe(0);
});

test('only task managers can change the repeat settings', function () {
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    $followed = Task::factory()->createdBy(createUser())->create(['company_id' => $this->company->id]);
    $followed->followers()->attach($this->employee->id);

    repeat($followed)->assertForbidden();
});
