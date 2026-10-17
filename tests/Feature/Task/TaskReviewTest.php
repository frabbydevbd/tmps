<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    $this->statuses = TaskStatus::pluck('id', 'category');
    $this->reviewer = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->task = Task::factory()->createdBy($this->user)->create([
        'company_id' => $this->company->id,
        'assignee_id' => $this->employee->id,
        'reviewer_id' => $this->reviewer->id,
        'task_status_id' => $this->statuses[TaskStatus::CATEGORY_REVIEW],
    ]);
});

/**
 * Sign in as the task's reviewer, who only has read access to tasks.
 */
function actAsReviewer(): User
{
    $reviewerUser = createUser(['employee_id' => test()->reviewer->id]);
    $reviewerUser->role->permissions()->sync(Permission::whereIn('slug', ['task.access'])->pluck('id'));
    cache()->forget("role:{$reviewerUser->role_id}:permissions");
    Passport::actingAs($reviewerUser);

    return $reviewerUser;
}

function reviewTask(Task $task, string $outcome, ?string $note = null)
{
    return test()->postJson(route('task.review', $task->id), array_filter(['outcome' => $outcome, 'note' => $note]));
}

test('a reviewer can be set when creating a task and changed later', function () {
    $taskId = $this->postJson(route('task.store'), [
        'title' => 'Prepare audit report',
        'assignee_id' => $this->employee->id,
        'reviewer_id' => $this->reviewer->id,
    ])->assertCreated()->assertJsonPath('data.reviewer.id', $this->reviewer->id)->json('data.id');

    $other = Employee::factory()->create(['company_id' => $this->company->id]);
    $task = Task::find($taskId);
    $this->patchJson(route('task.update', $taskId), ['reviewer_id' => $other->id, 'lock_version' => $task->lock_version])
        ->assertOk()
        ->assertJsonPath('data.reviewer.id', $other->id);

    expect($task->activities()->where('event', 'updated')->latest('id')->first()->changes['reviewer_id'])->toBe([
        'from' => ['id' => $this->reviewer->id, 'name' => $this->reviewer->name],
        'to' => ['id' => $other->id, 'name' => $other->name],
    ]);
});

test('the reviewer must be someone other than the primary assignee', function () {
    $this->postJson(route('task.store'), [
        'title' => 'Self review',
        'assignee_id' => $this->employee->id,
        'reviewer_id' => $this->employee->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');

    $this->patchJson(route('task.update', $this->task->id), ['assignee_id' => $this->reviewer->id, 'lock_version' => $this->task->fresh()->lock_version])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reviewer_id');
});

test('a task with a reviewer cannot be moved straight to done', function () {
    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonMissing(['category' => TaskStatus::CATEGORY_DONE, 'name' => 'Done']);

    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE]])
        ->assertUnprocessable()
        ->assertJsonPath('message', "This task needs its reviewer's approval. Move it to a review status instead.");

    expect($this->task->fresh()->completed_at)->toBeNull();
});

test('a task without a reviewer can still be completed directly', function () {
    $this->task->update(['reviewer_id' => null]);

    $this->postJson(route('task.transition', $this->task->id), ['task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE]])
        ->assertOk()
        ->assertJsonPath('data.status.category', TaskStatus::CATEGORY_DONE);
});

test('the reviewer approves a task waiting for review, which completes it', function () {
    $reviewerUser = actAsReviewer();

    $this->getJson(route('task.show', $this->task->id))
        ->assertOk()
        ->assertJsonPath('data.abilities.review', true);

    reviewTask($this->task, 'approved', 'Looks good.')
        ->assertOk()
        ->assertJsonPath('message', 'Approved and completed.')
        ->assertJsonPath('data.status.category', TaskStatus::CATEGORY_DONE)
        ->assertJsonPath('data.latest_review.event', 'review_approved')
        ->assertJsonPath('data.latest_review.reason', 'Looks good.')
        ->assertJsonPath('data.latest_review.user.name', $reviewerUser->name)
        ->assertJsonPath('data.abilities.review', false);

    expect($this->task->fresh()->completed_at)->not->toBeNull();
});

test('the reviewer can send a task back with a note', function () {
    actAsReviewer();

    reviewTask($this->task, 'changes_requested')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('note');

    reviewTask($this->task, 'changes_requested', 'Add the March figures.')
        ->assertOk()
        ->assertJsonPath('data.status.category', TaskStatus::CATEGORY_IN_PROGRESS)
        ->assertJsonPath('data.latest_review.event', 'review_changes_requested')
        ->assertJsonPath('data.latest_review.reason', 'Add the March figures.');

    expect($this->task->activities()->where('event', 'review_changes_requested')->value('changes'))->toBe([
        'task_status_id' => [
            'from' => ['id' => $this->statuses[TaskStatus::CATEGORY_REVIEW], 'name' => 'In Review'],
            'to' => ['id' => $this->statuses[TaskStatus::CATEGORY_IN_PROGRESS], 'name' => 'In Progress'],
        ],
    ]);
});

test('only the reviewer can review, and only while the task is in review', function () {
    reviewTask($this->task, 'approved')
        ->assertForbidden()
        ->assertJsonPath('message', 'Only the reviewer of this task can approve it or request changes.');

    actAsReviewer();
    $this->task->update(['task_status_id' => $this->statuses[TaskStatus::CATEGORY_IN_PROGRESS]]);

    reviewTask($this->task, 'approved')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This task is not waiting for review.');
});

test('approval still needs the checklist finished', function () {
    $this->task->checklistItems()->create(['title' => 'Attach the signed copy', 'display_order' => 1]);
    actAsReviewer();

    reviewTask($this->task, 'approved')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Complete all checklist items first.');
});

test('the reviewer can see tasks they review under their own involvement filter', function () {
    Task::factory()->create(['company_id' => $this->company->id]);
    actAsReviewer();

    $this->getJson(route('task.index', ['involvement' => 'reviewing']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->task->id);
});

test('bulk completion reports reviewed tasks as failed', function () {
    $this->postJson(route('task.bulk'), [
        'task_ids' => [$this->task->id],
        'action' => 'status',
        'task_status_id' => $this->statuses[TaskStatus::CATEGORY_DONE],
    ])->assertOk()
        ->assertJsonPath('data.failed.0.id', $this->task->id)
        ->assertJsonPath('data.failed.0.message', "This task needs its reviewer's approval. Move it to a review status instead.");
});
