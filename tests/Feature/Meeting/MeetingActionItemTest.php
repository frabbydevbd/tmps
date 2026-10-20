<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->parse('2026-10-20 08:00:00'));
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    $this->colleague = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $this->meeting = Meeting::findOrFail($this->postJson(route('meeting.store'), [
        'title' => 'Release planning',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'UTC',
        'project_id' => $this->project->id,
        'participants' => [['employee_id' => $this->colleague->id, 'is_required' => true]],
    ])->assertCreated()->json('data.id'));
});

function addActionItem(array $attributes): int
{
    return test()->postJson(route('meeting.action-item.store', test()->meeting->id), $attributes)
        ->assertCreated()
        ->json('data.action_items.'.(count(test()->meeting->actionItems()->get()) - 1).'.id');
}

test('making a task can change its title, owner, priority, due date and project', function () {
    $other = Project::factory()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $itemId = addActionItem(['title' => 'Write release notes', 'assignee_id' => $this->colleague->id, 'due_date' => '2026-10-25']);

    $this->postJson(route('meeting.action-item.convert', [$this->meeting->id, $itemId]), [
        'title' => 'Write the 2.4 release notes',
        'assignee_id' => $this->employee->id,
        'priority' => Task::PRIORITY_URGENT,
        'due_date' => '2026-10-27',
        'project_id' => $other->id,
    ])->assertOk();

    $task = Task::withoutGlobalScopes()->where('origin_type', 'meeting')->sole();
    expect($task->title)->toBe('Write the 2.4 release notes')
        ->and($task->assignee_id)->toBe($this->employee->id)
        ->and($task->priority)->toBe(Task::PRIORITY_URGENT)
        ->and($task->due_date->toDateString())->toBe('2026-10-27')
        ->and($task->project_id)->toBe($other->id);
});

test('making a task can leave the project out', function () {
    $itemId = addActionItem(['title' => 'Book a room']);

    $this->postJson(route('meeting.action-item.convert', [$this->meeting->id, $itemId]), ['project_id' => null])->assertOk();

    expect(Task::withoutGlobalScopes()->where('origin_type', 'meeting')->sole()->project_id)->toBeNull();
});

test('a task cannot go into an archived or unknown project', function () {
    $archived = Project::factory()->archived()->create(['company_id' => $this->company->id, 'manager_id' => $this->employee->id]);
    $itemId = addActionItem(['title' => 'Book a room']);

    $this->postJson(route('meeting.action-item.convert', [$this->meeting->id, $itemId]), ['project_id' => $archived->id])->assertUnprocessable();
    $this->postJson(route('meeting.action-item.convert', [$this->meeting->id, $itemId]), ['project_id' => 999999])->assertUnprocessable();

    expect(Task::withoutGlobalScopes()->where('origin_type', 'meeting')->count())->toBe(0);
});

test('all open action items become tasks in one go, each with its own owner and due date', function () {
    $first = addActionItem(['title' => 'Write release notes', 'assignee_id' => $this->colleague->id, 'due_date' => '2026-10-25']);
    addActionItem(['title' => 'Book a room']);
    $this->postJson(route('meeting.action-item.convert', [$this->meeting->id, $first]))->assertOk();
    addActionItem(['title' => 'Update the runbook', 'assignee_id' => $this->employee->id]);

    $response = $this->postJson(route('meeting.action-item.convert-all', $this->meeting->id))
        ->assertOk()
        ->assertJsonPath('data.converted', 2)
        ->assertJsonPath('data.failed', []);

    expect(collect($response->json('data.meeting.action_items'))->every(fn ($item) => $item['task'] !== null))->toBeTrue();
    $tasks = Task::withoutGlobalScopes()->where('origin_type', 'meeting')->get()->keyBy('title');
    expect($tasks)->toHaveCount(3)
        ->and($tasks['Book a room']->assignee_id)->toBeNull()
        ->and($tasks['Update the runbook']->assignee_id)->toBe($this->employee->id)
        ->and($tasks->pluck('project_id')->unique()->all())->toBe([$this->project->id]);
});

test('converting all can choose the project and reports when nothing is left', function () {
    addActionItem(['title' => 'Book a room']);

    $this->postJson(route('meeting.action-item.convert-all', $this->meeting->id), ['project_id' => null])
        ->assertOk()
        ->assertJsonPath('data.converted', 1);
    expect(Task::withoutGlobalScopes()->where('origin_type', 'meeting')->sole()->project_id)->toBeNull();

    $this->postJson(route('meeting.action-item.convert-all', $this->meeting->id))->assertUnprocessable();
});

test('converting all needs permission to create tasks', function () {
    addActionItem(['title' => 'Book a room']);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['meeting.access', 'meeting.edit', 'task.access', 'all.meeting.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    $this->postJson(route('meeting.action-item.convert-all', $this->meeting->id))->assertForbidden();
});
