<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comments belong to a task: anyone who can see the task can read them and,
 * while it is not archived, comment and reply. Authors edit their own
 * comments; authors and task managers delete them. A mention never grants
 * access to the task.
 */
final class TaskCommentService
{
    public function __construct(
        protected TaskActivityService $activityService,
        protected TaskNotifier $notifier,
    ) {}

    /**
     * Top-level comments, newest first, each with its replies oldest first.
     * Deleted replies are left out; a deleted comment stays only while it
     * still has replies, to hold its thread together.
     */
    public function getAllComment(Task $task, array $data): LengthAwarePaginator
    {
        $comments = $task->comments()
            ->whereNull('parent_id')
            ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereHas('replies', fn ($replies) => $replies->whereNull('deleted_at')))
            ->with([...$this->relations(), 'replies' => fn ($query) => $query->whereNull('deleted_at')->with($this->relations())])
            ->orderByDesc('id')
            ->paginate($data['paginate'] ?? 20);

        $this->addAbilities($task, $comments->getCollection()->flatMap(
            fn (TaskComment $comment) => [$comment, ...$comment->replies],
        ));

        return $comments;
    }

    public function storeComment(Task $task, array $data): TaskComment
    {
        $this->assertWritable($task);
        $parentId = $this->threadParentId($task, $data['parent_id'] ?? null);
        $mentionIds = $this->mentionIds($data['body']);

        $comment = DB::transaction(function () use ($task, $data, $parentId, $mentionIds) {
            $comment = $task->comments()->create([
                'parent_id' => $parentId,
                'user_id' => auth('api')->id(),
                'body' => $data['body'],
            ]);
            $comment->mentions()->sync($mentionIds);
            $this->activityService->record($task, $parentId ? 'comment_replied' : 'comment_added', [
                'comment' => ['to' => $this->describe($comment)],
            ]);

            return $comment;
        });

        $this->notifier->commentPosted($task, $comment, $mentionIds);

        return $this->showComment($task, $comment);
    }

    public function updateComment(Task $task, TaskComment $comment, array $data): TaskComment
    {
        $this->assertWritable($task);
        if ($comment->isDeleted()) {
            throw new ApiException('This comment was deleted.', 422);
        }

        if ($comment->user_id !== auth('api')->id()) {
            throw new ApiException('Only the author can edit this comment.', 403);
        }

        $mentionIds = $this->mentionIds($data['body']);
        if ($data['body'] === $comment->body) {
            return $this->showComment($task, $comment);
        }

        $newMentionIds = array_values(array_diff($mentionIds, $comment->mentions()->pluck('employees.id')->all()));
        DB::transaction(function () use ($task, $comment, $data, $mentionIds) {
            $comment->forceFill(['body' => $data['body'], 'edited_at' => now()])->save();
            $comment->mentions()->sync($mentionIds);
            $this->activityService->record($task, 'comment_edited', ['comment' => ['to' => $this->describe($comment)]]);
        });
        $this->notifier->commentPosted($task, $comment, $newMentionIds, isNew: false);

        return $this->showComment($task, $comment);
    }

    /**
     * The text and mentions are removed; the row stays so replies keep their thread.
     */
    public function destroyComment(Task $task, TaskComment $comment): TaskComment
    {
        if ($comment->isDeleted()) {
            throw new ApiException('This comment was already deleted.', 422);
        }

        $user = auth('api')->user();
        if ($comment->user_id !== $user->id && ! $task->isManageableBy($user)) {
            throw new ApiException('You can delete only your own comments.', 403);
        }

        DB::transaction(function () use ($task, $comment, $user) {
            $comment->forceFill(['body' => null, 'deleted_at' => now(), 'deleted_by' => $user->id])->save();
            $comment->mentions()->detach();
            $this->activityService->record($task, 'comment_deleted', ['comment' => ['from' => ['id' => $comment->id]]]);
        });

        return $this->showComment($task, $comment);
    }

    public function showComment(Task $task, TaskComment $comment): TaskComment
    {
        $comment->load($this->relations());
        $this->addAbilities($task, collect([$comment]));
        $comment->mentionAccess = $this->mentionAccess($task, $comment->mentions);

        return $comment;
    }

    /**
     * Users behind the mentioned employees who can open the task. Only they
     * are told about a mention.
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, User>
     */
    public function mentionedUsersWithAccess(Task $task, Collection $employees): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        return User::whereIn('employee_id', $employees->pluck('id'))
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $user) => Task::accessible($user)->whereKey($task->id)->exists())
            ->values();
    }

    /**
     * Whether each mentioned person can open the task, keyed by employee ID.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, bool>
     */
    private function mentionAccess(Task $task, Collection $employees): array
    {
        $allowed = $this->mentionedUsersWithAccess($task, $employees)->pluck('employee_id')->all();

        return $employees->mapWithKeys(fn (Employee $employee) => [$employee->id => in_array($employee->id, $allowed, true)])->all();
    }

    /**
     * A reply to a reply joins the top-level comment's thread.
     */
    private function threadParentId(Task $task, ?int $parentId): ?int
    {
        if (! $parentId) {
            return null;
        }

        $parent = $task->comments()->find($parentId);
        if (! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'The comment you are replying to was not found.']);
        }

        $root = $parent->parent_id ? $task->comments()->findOrFail($parent->parent_id) : $parent;
        if ($root->isDeleted()) {
            throw ValidationException::withMessages(['parent_id' => 'This thread was deleted.']);
        }

        return $root->id;
    }

    /**
     * @return array<int, int>
     */
    private function mentionIds(string $body): array
    {
        $ids = TaskComment::mentionedIds($body);
        if (count($ids) > TaskComment::MAX_MENTIONS) {
            throw ValidationException::withMessages(['body' => 'Mention at most '.TaskComment::MAX_MENTIONS.' people in one comment.']);
        }

        if ($ids && Employee::withoutGlobalScopes()->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['body' => 'One of the mentioned people was not found.']);
        }

        return $ids;
    }

    private function addAbilities(Task $task, Collection $comments): void
    {
        $user = auth('api')->user();
        $canModerate = $task->isManageableBy($user);
        $writable = ! $task->isArchived();

        $comments->each(function (TaskComment $comment) use ($user, $canModerate, $writable) {
            $own = $comment->user_id === $user->id;
            $comment->abilities = [
                'edit' => $writable && $own && ! $comment->isDeleted(),
                'delete' => ($own || $canModerate) && ! $comment->isDeleted(),
            ];
        });
    }

    private function assertWritable(Task $task): void
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before commenting.', 422);
        }
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(TaskComment $comment): array
    {
        $plain = preg_replace_callback(TaskComment::MENTION_PATTERN, function (array $match) use ($comment) {
            $name = $comment->relationLoaded('mentions')
                ? $comment->mentions->firstWhere('id', (int) $match[1])?->name
                : Employee::withoutGlobalScopes()->whereKey($match[1])->value('name');

            return '@'.($name ?? 'someone');
        }, (string) $comment->body);

        return ['id' => $comment->id, 'name' => Str::limit(Str::squish($plain), 120)];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return ['user:id,name,image,email', 'mentions:id,name,code,image'];
    }
}
