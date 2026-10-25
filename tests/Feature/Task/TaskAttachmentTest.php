<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskAttachment;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    attachmentPermissions($this->user);
    Passport::actingAs($this->user);

    $this->task = Task::factory()->create(['company_id' => $this->company->id, 'assignee_id' => $this->employee->id]);
});

function attachmentPermissions(User $user): void
{
    $user->role->permissions()->sync(Permission::whereIn('slug', ['task.access', 'task.edit'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");
}

function attachFile(Task $task, UploadedFile $file)
{
    return test()->post(route('task.attachment.store', $task->id), ['file' => $file], ['Accept' => 'application/json']);
}

test('a file is stored privately and listed without its storage path', function () {
    $response = attachFile($this->task, UploadedFile::fake()->create('Release plan.pdf', 120, 'application/pdf'))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Release plan.pdf')
        ->assertJsonPath('data.extension', 'pdf')
        ->assertJsonPath('data.is_inline', true)
        ->assertJsonPath('data.uploadedBy.name', $this->user->name)
        ->assertJsonMissingPath('data.path')
        ->assertJsonMissingPath('data.disk');

    $attachment = TaskAttachment::find($response->json('data.id'));
    Storage::disk('local')->assertExists($attachment->path);
    expect($attachment->path)->toStartWith("task-attachments/{$this->task->id}/")
        ->and($attachment->path)->not->toContain('Release plan')
        ->and($attachment->checksum)->toHaveLength(64);

    $this->getJson(route('task.attachment.index', $this->task->id))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('task.show', $this->task->id))->assertJsonPath('data.attachments_count', 1);
    expect($this->task->activities()->where('event', 'attachment_added')->first()->changes['attachment']['to']['name'])->toBe('Release plan.pdf');
});

test('downloads stream the file with safe headers', function () {
    $id = attachFile($this->task, UploadedFile::fake()->createWithContent('notes.txt', 'hello world'))->json('data.id');

    $response = $this->get(route('task.attachment.download', [$this->task->id, $id]));
    $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe('hello world')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;');

    // Only images and PDFs open inline.
    $this->get(route('task.attachment.download', [$this->task->id, $id, 'inline' => 1]))
        ->assertHeader('Content-Disposition', 'attachment; filename=notes.txt');
});

test('unsafe or oversized files are refused', function () {
    attachFile($this->task, UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>'))
        ->assertJsonValidationErrors('file');
    attachFile($this->task, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))
        ->assertJsonValidationErrors('file');
    // Renaming does not help: the content is checked too.
    $disguised = tempnam(sys_get_temp_dir(), 'att');
    file_put_contents($disguised, '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');
    attachFile($this->task, new UploadedFile($disguised, 'innocent.txt', null, null, true))
        ->assertJsonValidationErrors(['file' => 'This kind of file cannot be attached.']);

    config(['tasks.attachments.max_kb' => 10]);
    attachFile($this->task, UploadedFile::fake()->create('big.pdf', 50, 'application/pdf'))->assertJsonValidationErrors('file');

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('a task holds a limited number of files', function () {
    config(['tasks.attachments.max_per_task' => 1]);
    attachFile($this->task, UploadedFile::fake()->create('one.pdf', 5, 'application/pdf'))->assertCreated();

    attachFile($this->task, UploadedFile::fake()->create('two.pdf', 5, 'application/pdf'))->assertJsonValidationErrors('file');
});

test('people who cannot see the task cannot list, download or add files', function () {
    $hidden = Task::factory()->createdBy(createUser())->create();
    $attachment = TaskAttachment::factory()->create(['task_id' => $hidden->id]);

    $this->getJson(route('task.attachment.index', $hidden->id))->assertNotFound();
    $this->get(route('task.attachment.download', [$hidden->id, $attachment->id]), ['Accept' => 'application/json'])->assertNotFound();
    attachFile($hidden, UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'))->assertNotFound();
    // Another task's file cannot be reached through a visible task.
    $this->get(route('task.attachment.download', [$this->task->id, $attachment->id]), ['Accept' => 'application/json'])->assertNotFound();
});

test('the uploader or a task manager removes a file and it can no longer be downloaded', function () {
    $id = attachFile($this->task, UploadedFile::fake()->create('plan.pdf', 5, 'application/pdf'))->json('data.id');

    $follower = createUser(['employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id]);
    attachmentPermissions($follower);
    $this->task->followers()->attach($follower->employee_id);
    Passport::actingAs($follower);
    $this->getJson(route('task.attachment.index', $this->task->id))->assertJsonPath('data.0.abilities.delete', false);
    $this->deleteJson(route('task.attachment.destroy', [$this->task->id, $id]))->assertForbidden();

    Passport::actingAs($this->user);
    $this->deleteJson(route('task.attachment.destroy', [$this->task->id, $id]))->assertOk();

    $this->getJson(route('task.attachment.index', $this->task->id))->assertJsonCount(0, 'data');
    $this->get(route('task.attachment.download', [$this->task->id, $id]), ['Accept' => 'application/json'])->assertNotFound();
    // Kept in storage until a retention policy decides otherwise.
    Storage::disk('local')->assertExists(TaskAttachment::find($id)->path);
    expect($this->task->activities()->where('event', 'attachment_removed')->exists())->toBeTrue();
});

test('archived tasks keep their files readable but take no new ones', function () {
    $id = attachFile($this->task, UploadedFile::fake()->create('plan.pdf', 5, 'application/pdf'))->json('data.id');
    $this->task->update(['archived_at' => now()]);

    attachFile($this->task, UploadedFile::fake()->create('late.pdf', 5, 'application/pdf'))->assertUnprocessable();
    $this->get(route('task.attachment.download', [$this->task->id, $id]))->assertOk();
});
