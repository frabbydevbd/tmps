<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\Task\TaskAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files on a task. Anyone who can see the task may read them and, while the
 * task is not archived, add more; the uploader and task managers remove them.
 * Files are served only through download() after the task's access check.
 */
final class TaskAttachmentService
{
    /**
     * Content a browser could run, refused whatever the file is called.
     */
    private const BLOCKED_MIME_TYPES = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml',
        'application/javascript', 'text/javascript', 'application/x-httpd-php', 'text/x-php',
        'application/x-msdownload', 'application/x-dosexec', 'application/x-sh', 'text/x-shellscript',
    ];

    public function __construct(protected TaskActivityService $activityService) {}

    public function getAllAttachment(Task $task): Collection
    {
        $attachments = $task->attachments()
            ->whereNull('deleted_at')
            ->with('uploadedBy:id,name,image,email')
            ->orderByDesc('id')
            ->get();
        $this->addAbilities($task, $attachments);

        return $attachments;
    }

    public function storeAttachment(Task $task, UploadedFile $file): TaskAttachment
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before adding files.', 422);
        }

        $limit = config('tasks.attachments.max_per_task');
        if ($task->attachments()->whereNull('deleted_at')->count() >= $limit) {
            throw ValidationException::withMessages(['file' => "A task can hold at most {$limit} files. Remove one first."]);
        }

        $mimeType = (string) $file->getMimeType();
        if (in_array($mimeType, self::BLOCKED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['file' => 'This kind of file cannot be attached.']);
        }

        $disk = config('tasks.attachments.disk');
        $extension = Str::lower($file->getClientOriginalExtension());
        $path = $file->storeAs("task-attachments/{$task->id}", Str::uuid().'.'.$extension, $disk);
        if ($path === false) {
            throw new ApiException('The file could not be saved. Please try again.', 500);
        }

        try {
            $attachment = DB::transaction(function () use ($task, $file, $extension, $mimeType, $disk, $path) {
                $attachment = $task->attachments()->create([
                    'uploaded_by' => auth('api')->id(),
                    'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
                    'extension' => $extension,
                    'mime_type' => Str::limit($mimeType, 150, ''),
                    'size' => $file->getSize(),
                    'disk' => $disk,
                    'path' => $path,
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                ]);
                $this->activityService->record($task, 'attachment_added', ['attachment' => ['to' => $this->describe($attachment)]]);

                return $attachment;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }

        return $this->showAttachment($task, $attachment);
    }

    /**
     * The file leaves the task; it stays in storage until a retention policy says otherwise.
     */
    public function destroyAttachment(Task $task, TaskAttachment $attachment): TaskAttachment
    {
        if ($attachment->isDeleted()) {
            throw new ApiException('Data not found.', 404);
        }

        $user = auth('api')->user();
        if ($attachment->uploaded_by !== $user->id && ! $task->isManageableBy($user)) {
            throw new ApiException('You can remove only the files you added.', 403);
        }

        DB::transaction(function () use ($task, $attachment, $user) {
            $attachment->forceFill(['deleted_at' => now(), 'deleted_by' => $user->id])->save();
            $this->activityService->record($task, 'attachment_removed', ['attachment' => ['from' => $this->describe($attachment)]]);
        });

        return $this->showAttachment($task, $attachment);
    }

    /**
     * Images and PDFs may open in the browser; everything else downloads.
     */
    public function download(TaskAttachment $attachment, bool $inline): StreamedResponse
    {
        $storage = Storage::disk($attachment->disk);
        if ($attachment->isDeleted() || ! $storage->exists($attachment->path)) {
            throw new ApiException('Data not found.', 404);
        }

        $headers = [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        return $storage->response(
            $attachment->path,
            $attachment->original_name,
            $headers,
            $inline && $attachment->isInline() ? 'inline' : 'attachment',
        );
    }

    public function showAttachment(Task $task, TaskAttachment $attachment): TaskAttachment
    {
        $attachment->load('uploadedBy:id,name,image,email');
        $this->addAbilities($task, collect([$attachment]));

        return $attachment;
    }

    private function addAbilities(Task $task, Collection $attachments): void
    {
        $user = auth('api')->user();
        $canModerate = $task->isManageableBy($user);

        $attachments->each(fn (TaskAttachment $attachment) => $attachment->abilities = [
            'delete' => ! $attachment->isDeleted() && ($attachment->uploaded_by === $user->id || $canModerate),
        ]);
    }

    /**
     * Keep the name readable but free of path parts and control characters.
     */
    private function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', basename(str_replace('\\', '/', $name)));

        return $name !== '' ? $name : 'file';
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(TaskAttachment $attachment): array
    {
        return ['id' => $attachment->id, 'name' => $attachment->original_name];
    }
}
