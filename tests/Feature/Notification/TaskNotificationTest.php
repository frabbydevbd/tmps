<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Notifications\Task\TaskNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->statuses = TaskStatus::pluck('id', 'category');

    $this->manager = notifiedPerson($this->company);
    $this->worker = notifiedPerson($this->company);
    $this->reviewer = notifiedPerson($this->company);
    Passport::actingAs($this->manager);

    $this->task = Task::factory()->createdBy($this->manager)->create(['company_id' => $this->company->id])->refresh();
});

function notifiedPerson(Company $company): User
{
    $user = createUser(['employee_id' => Employee::factory()->create(['company_id' => $company->id])->id]);
    $user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.create', 'task.edit', 'all.company.access', 'all.branch.access'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");

    return $user;
}

function kindsFor(User $user): array
{
    return $user->notifications()->pluck('data')->pluck('kind')->all();
}

test('assigning someone tells them, but nobody hears about their own action', function () {
    $this->putJson(route('task.update', $this->task->id), [
        'assignee_id' => $this->worker->employee_id,
        'reviewer_id' => $this->reviewer->employee_id,
        'lock_version' => $this->task->lock_version,
    ])->assertOk();

    $notice = $this->worker->notifications()->first();
    expect($notice->data['kind'])->toBe(TaskNotification::ASSIGNED)
        ->and($notice->data['task']['code'])->toBe($this->task->code)
        ->and($notice->data['actor']['name'])->toBe($this->manager->name)
        ->and($this->reviewer->notifications()->first()->data['details'])->toBe(['role' => 'reviewer'])
        ->and($this->manager->notifications()->count())->toBe(0);

    // Saving again without a change sends nothing new.
    $this->putJson(route('task.update', $this->task->id), ['title' => 'Renamed', 'lock_version' => $this->task->refresh()->lock_version])->assertOk();
    expect($this->worker->notifications()->count())->toBe(1);
});

test('a new task notifies its assignee and supporting members', function () {
    $this->postJson(route('task.store'), [
        'title' => 'Prepare demo',
        'assignee_id' => $this->worker->employee_id,
        'member_ids' => [$this->reviewer->employee_id],
    ])->assertCreated();

    expect(kindsFor($this->worker))->toBe([TaskNotification::ASSIGNED])
        ->and(kindsFor($this->reviewer))->toBe([TaskNotification::MEMBER_ADDED]);
});

test('review moves ask the reviewer and report the outcome to the assignee', function () {
    $this->task->update(['assignee_id' => $this->worker->employee_id, 'reviewer_id' => $this->reviewer->employee_id]);

    Passport::actingAs($this->worker);
    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses[TaskStatus::CATEGORY_REVIEW]])->assertOk();
    expect(kindsFor($this->reviewer))->toBe([TaskNotification::REVIEW_REQUESTED])
        ->and(kindsFor($this->manager))->toBe([TaskNotification::STATUS_CHANGED])
        ->and(kindsFor($this->worker))->toBe([]);

    Passport::actingAs($this->reviewer);
    $this->postJson(route('task.review', $this->task->id), ['outcome' => 'changes_requested', 'note' => 'Add tests'])->assertOk();
    $outcome = $this->worker->notifications()->first();
    expect($outcome->data['kind'])->toBe(TaskNotification::REVIEWED)
        ->and($outcome->data['details']['event'])->toBe('review_changes_requested')
        ->and($outcome->data['details']['reason'])->toBe('Add tests');
});

test('mentions reach only people who can open the task; others on it get a comment notice', function () {
    $this->task->update(['assignee_id' => $this->worker->employee_id]);
    $outsider = notifiedPerson(Company::factory()->create());

    $this->postJson(route('task.comment.store', $this->task->id), [
        'body' => "<@{$this->worker->employee_id}> please check, and <@{$outsider->employee_id}> too",
    ])->assertCreated();

    expect(kindsFor($this->worker))->toBe([TaskNotification::MENTIONED])
        ->and($outsider->notifications()->count())->toBe(0)
        ->and($this->manager->notifications()->count())->toBe(0);

    Passport::actingAs($this->worker);
    $this->postJson(route('task.comment.store', $this->task->id), ['body' => 'Done, looks good'])->assertCreated();
    expect(kindsFor($this->manager))->toBe([TaskNotification::COMMENTED]);

    // Editing only tells newly mentioned people.
    $commentId = $this->task->comments()->latest('id')->value('id');
    $this->task->followers()->attach($this->reviewer->employee_id);
    $this->putJson(route('task.comment.update', [$this->task->id, $commentId]), ['body' => "Done, looks good <@{$this->reviewer->employee_id}>"])->assertOk();
    expect(kindsFor($this->reviewer))->toBe([TaskNotification::MENTIONED])
        ->and($this->manager->notifications()->count())->toBe(1);
});

test('switched-off kinds are not sent', function () {
    Passport::actingAs($this->worker);
    $this->putJson(route('notification.preferences.update'), ['settings' => ['assigned' => false]])
        ->assertOk()
        ->assertJsonPath('data.0', ['kind' => 'assigned', 'label' => 'Assigned to me or asked to review', 'enabled' => false]);
    $this->putJson(route('notification.preferences.update'), ['settings' => ['nonsense' => false]])->assertUnprocessable();

    Passport::actingAs($this->manager);
    $this->putJson(route('task.update', $this->task->id), ['assignee_id' => $this->worker->employee_id, 'lock_version' => $this->task->lock_version])->assertOk();

    expect($this->worker->notifications()->count())->toBe(0);
});

test('the list shows only my notifications and hides tasks I can no longer open', function () {
    $this->putJson(route('task.update', $this->task->id), ['assignee_id' => $this->worker->employee_id, 'lock_version' => $this->task->lock_version])->assertOk();
    $this->postJson(route('task.comment.store', $this->task->id), ['body' => 'Kick-off on Monday'])->assertCreated();

    Passport::actingAs($this->worker);
    $this->getJson(route('notification.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('unread_count', 2)
        ->assertJsonPath('data.1.task.title', $this->task->title)
        ->assertJsonPath('data.1.is_accessible', true);

    // Losing the task hides its details in old notifications.
    $this->task->refresh()->update(['assignee_id' => null]);
    $this->getJson(route('notification.index'))
        ->assertJsonPath('data.0.is_accessible', false)
        ->assertJsonPath('data.0.task.title', null)
        ->assertJsonPath('data.0.details', []);

    $id = $this->worker->notifications()->first()->id;
    $this->postJson(route('notification.read', $id))->assertOk()->assertJsonPath('data.unread_count', 1);
    $this->getJson(route('notification.index', ['filter' => 'unread']))->assertJsonCount(1, 'data');
    $this->postJson(route('notification.read-all'))->assertOk();
    $this->getJson(route('notification.unread-count'))->assertJsonPath('data.unread_count', 0);

    Passport::actingAs($this->manager);
    $this->postJson(route('notification.read', $id))->assertNotFound();
});

test('due reminders go to assignees once per due date', function () {
    $this->task->update(['assignee_id' => $this->worker->employee_id, 'due_date' => today()->addDay()]);
    $late = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->worker->employee_id, 'due_date' => today()->subDays(2)]);
    Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->worker->employee_id, 'due_date' => today()->subDay(), 'task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE]]);
    Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->worker->employee_id, 'due_date' => today()->addDays(5)]);

    $this->artisan('tasks:send-due-reminders')->expectsOutput('Sent 2 task reminder(s).')->assertSuccessful();
    $this->artisan('tasks:send-due-reminders')->expectsOutput('Sent 0 task reminder(s).')->assertSuccessful();

    expect(collect(kindsFor($this->worker))->sort()->values()->all())->toBe([TaskNotification::DUE_SOON, TaskNotification::OVERDUE])
        ->and($this->worker->notifications()->get()->firstWhere('data.kind', 'overdue')->data['task']['id'])->toBe($late->id);

    // A new due date is a new reminder.
    $late->update(['due_date' => today()->subDay()]);
    $this->artisan('tasks:send-due-reminders')->expectsOutput('Sent 1 task reminder(s).');
});
