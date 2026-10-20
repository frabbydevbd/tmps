<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Rahim', 'last_name' => 'Uddin']);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    onlyTaskPermissions($this->user);
    Passport::actingAs($this->user);

    $this->task = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
});

function onlyTaskPermissions(User $user, array $slugs = ['task.access', 'task.create', 'task.edit']): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function postComment(Task $task, string $body, ?int $parentId = null)
{
    return test()->postJson(route('task.comment.store', $task->id), array_filter(['body' => $body, 'parent_id' => $parentId]));
}

test('anyone who sees the task can comment and the history records it', function () {
    postComment($this->task, '  Deploy window is Friday 6pm.  ')
        ->assertCreated()
        ->assertJsonPath('data.body', 'Deploy window is Friday 6pm.')
        ->assertJsonPath('data.user.name', $this->user->name)
        ->assertJsonPath('data.abilities', ['edit' => true, 'delete' => true]);

    $this->getJson(route('task.show', $this->task->id))->assertJsonPath('data.comments_count', 1);
    expect($this->task->activities()->where('event', 'comment_added')->first()->changes['comment']['to']['name'])
        ->toBe('Deploy window is Friday 6pm.');
});

test('comments are listed newest first with their replies in order', function () {
    $first = postComment($this->task, 'First')->json('data.id');
    postComment($this->task, 'Second');
    postComment($this->task, 'Reply one', $first)->assertCreated()->assertJsonPath('data.parent_id', $first);
    $replyId = postComment($this->task, 'Reply two', $first)->json('data.id');
    // Replying to a reply stays in the same thread.
    postComment($this->task, 'Reply three', $replyId)->assertJsonPath('data.parent_id', $first);

    $this->getJson(route('task.comment.index', $this->task->id))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.body', 'Second')
        ->assertJsonPath('data.1.body', 'First')
        ->assertJsonPath('data.1.replies.0.body', 'Reply one')
        ->assertJsonPath('data.1.replies.2.body', 'Reply three');
});

test('mentions are stored and report who cannot open the task', function () {
    $colleague = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Karim', 'last_name' => 'Hasan']);
    createUser(['employee_id' => $colleague->id]);
    $outsider = Employee::factory()->create(['first_name' => 'Outside', 'last_name' => 'Person']);
    createUser(['employee_id' => $outsider->id]);
    $this->task->members()->attach($colleague->id);

    $response = postComment($this->task, "<@{$colleague->id}> can you check? cc <@{$outsider->id}>")
        ->assertCreated()
        ->assertJsonPath('data.mentions.0.name', 'Karim Hasan');

    expect(collect($response->json('data.mentions'))->pluck('can_access', 'name')->all())
        ->toBe(['Karim Hasan' => true, 'Outside Person' => false])
        ->and($this->task->activities()->where('event', 'comment_added')->first()->changes['comment']['to']['name'])
        ->toBe('@Karim Hasan can you check? cc @Outside Person');
});

test('unknown or too many mentions are rejected', function () {
    postComment($this->task, 'Hi <@999999>')->assertJsonValidationErrors(['body' => 'One of the mentioned people was not found.']);

    $people = Employee::factory()->count(21)->create()->map(fn ($employee) => "<@{$employee->id}>")->implode(' ');
    postComment($this->task, $people)->assertJsonValidationErrors('body');
});

test('only the author edits a comment and edits are marked', function () {
    $commentId = postComment($this->task, 'Typo hree')->json('data.id');

    $this->putJson(route('task.comment.update', [$this->task->id, $commentId]), ['body' => 'Typo here'])
        ->assertOk()
        ->assertJsonPath('data.body', 'Typo here')
        ->assertJsonPath('data.edited_at', fn ($value) => $value !== null);

    $other = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    onlyTaskPermissions($other);
    $this->task->followers()->attach($other->employee_id);
    Passport::actingAs($other);

    $this->putJson(route('task.comment.update', [$this->task->id, $commentId]), ['body' => 'Hijacked'])->assertForbidden();
    $this->deleteJson(route('task.comment.destroy', [$this->task->id, $commentId]))->assertForbidden();
});

test('a deleted comment keeps its place in the thread without its text', function () {
    $rootId = postComment($this->task, 'Root')->json('data.id');
    postComment($this->task, 'Reply', $rootId);

    $this->deleteJson(route('task.comment.destroy', [$this->task->id, $rootId]))
        ->assertOk()
        ->assertJsonPath('data.is_deleted', true)
        ->assertJsonPath('data.body', null);

    $this->getJson(route('task.comment.index', $this->task->id))
        ->assertJsonPath('data.0.is_deleted', true)
        ->assertJsonPath('data.0.abilities', ['edit' => false, 'delete' => false])
        ->assertJsonPath('data.0.replies.0.body', 'Reply');

    postComment($this->task, 'Late reply', $rootId)->assertJsonValidationErrors(['parent_id' => 'This thread was deleted.']);

    // Without replies a deleted comment leaves the list, and deleted replies never show.
    $loneId = postComment($this->task, 'Lone')->json('data.id');
    $this->deleteJson(route('task.comment.destroy', [$this->task->id, $loneId]))->assertOk();
    $replyId = $this->task->comments()->where('body', 'Reply')->value('id');
    $this->deleteJson(route('task.comment.destroy', [$this->task->id, $replyId]))->assertOk();
    $this->getJson(route('task.comment.index', $this->task->id))->assertJsonCount(0, 'data');
    $this->getJson(route('task.show', $this->task->id))->assertJsonPath('data.comments_count', 0);
    expect($this->task->activities()->where('event', 'comment_deleted')->count())->toBe(3);
});

test('task managers can remove other people\'s comments', function () {
    $author = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    $comment = TaskComment::factory()->create(['task_id' => $this->task->id, 'user_id' => $author->id]);

    // The acting user is the assignee, so they manage the task.
    $this->deleteJson(route('task.comment.destroy', [$this->task->id, $comment->id]))->assertOk();
});

test('comments of tasks the user cannot see are unreachable', function () {
    $hidden = Task::factory()->createdBy(createUser())->create();
    $comment = TaskComment::factory()->create(['task_id' => $hidden->id]);

    $this->getJson(route('task.comment.index', $hidden->id))->assertNotFound();
    postComment($hidden, 'Hello')->assertNotFound();
    // A comment of another task cannot be reached through a visible one.
    $this->putJson(route('task.comment.update', [$this->task->id, $comment->id]), ['body' => 'x'])->assertNotFound();
});

test('archived tasks are read-only for comments', function () {
    $this->task->update(['archived_at' => now()]);

    postComment($this->task, 'Too late')->assertUnprocessable();
    $this->getJson(route('task.comment.index', $this->task->id))->assertOk();
});

test('a reply must belong to the same task and the body is required', function () {
    $foreign = TaskComment::factory()->create();

    postComment($this->task, 'Reply', $foreign->id)->assertJsonValidationErrors('parent_id');
    postComment($this->task, '   ')->assertJsonValidationErrors('body');
});
