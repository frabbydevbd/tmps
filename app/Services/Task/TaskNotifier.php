<?php

namespace App\Services\Task;

use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Notifications\Task\TaskNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Decides who hears about a task event. Nobody is told about their own
 * action, inactive users and people who cannot open the task are skipped,
 * and each person's switched-off kinds are respected.
 */
final class TaskNotifier
{
    /**
     * New assignee, reviewer and supporting members of a task.
     *
     * @param  array<int, int>  $addedMemberIds
     */
    public function peopleChanged(Task $task, ?int $oldAssigneeId, ?int $oldReviewerId, array $addedMemberIds = []): void
    {
        if ($task->assignee_id && $task->assignee_id !== $oldAssigneeId) {
            $this->send($task, $this->usersOf([$task->assignee_id]), TaskNotification::ASSIGNED);
        }

        if ($task->reviewer_id && $task->reviewer_id !== $oldReviewerId) {
            $this->send($task, $this->usersOf([$task->reviewer_id]), TaskNotification::ASSIGNED, ['role' => 'reviewer']);
        }

        if ($addedMemberIds) {
            $this->send($task, $this->usersOf($addedMemberIds), TaskNotification::MEMBER_ADDED);
        }
    }

    /**
     * Moving into review asks the reviewer; a review outcome goes to the
     * people doing the work; any other move goes to everyone on the task.
     */
    public function statusChanged(Task $task, TaskStatus $from, TaskStatus $to, string $event, ?string $reason): void
    {
        $details = ['from' => $from->name, 'to' => $to->name, 'event' => $event, 'reason' => $reason ? Str::limit($reason, 160) : null];
        $everyone = $this->participants($task);

        if (in_array($event, ['review_approved', 'review_changes_requested'], true)) {
            $workers = $this->usersOf(array_filter([$task->assignee_id, ...$task->members()->pluck('employees.id')->all()]));
            $this->send($task, $workers, TaskNotification::REVIEWED, $details);
            $this->send($task, $everyone->diff($workers), TaskNotification::STATUS_CHANGED, $details);

            return;
        }

        $reviewer = $to->category === TaskStatus::CATEGORY_REVIEW && $task->reviewer_id ? $this->usersOf([$task->reviewer_id]) : collect();
        $this->send($task, $reviewer, TaskNotification::REVIEW_REQUESTED, $details);
        $this->send($task, $everyone->diff($reviewer), TaskNotification::STATUS_CHANGED, $details);
    }

    /**
     * Mentioned people get a mention; everyone else on the task (and the
     * thread's author for a reply) gets a comment notice.
     *
     * @param  array<int, int>  $mentionedEmployeeIds  only the newly mentioned people
     */
    public function commentPosted(Task $task, TaskComment $comment, array $mentionedEmployeeIds, bool $isNew = true): void
    {
        $details = ['comment_id' => $comment->id, 'thread_id' => $comment->parent_id ?? $comment->id, 'is_reply' => $comment->parent_id !== null];
        $mentioned = $this->usersOf($mentionedEmployeeIds);
        $this->send($task, $mentioned, TaskNotification::MENTIONED, $details);

        if (! $isNew) {
            return;
        }

        $audience = $this->participants($task);
        if ($comment->parent_id && ($rootAuthor = $comment->parent?->user_id)) {
            $audience = $audience->merge(User::whereKey($rootAuthor)->get())->unique('id');
        }
        $this->send($task, $audience->diff($mentioned), TaskNotification::COMMENTED, $details);
    }

    /**
     * Remind assignees about open tasks due tomorrow or past due. Each
     * reminder goes out once per task, person and due date, so re-running
     * the job is harmless. Returns how many reminders were sent.
     */
    public function sendDueReminders(): int
    {
        $sent = 0;
        $tomorrow = today()->addDay()->toDateString();

        Task::query()->open()
            ->whereNotNull('assignee_id')
            ->whereDate('due_date', '<=', $tomorrow)
            ->with('status:id,name,category')
            ->orderBy('id')
            ->chunkById(200, function (Collection $tasks) use ($tomorrow, &$sent) {
                foreach ($tasks as $task) {
                    $kind = $task->due_date->toDateString() === $tomorrow ? TaskNotification::DUE_SOON : ($task->isOverdue() ? TaskNotification::OVERDUE : null);
                    if (! $kind) {
                        continue;
                    }

                    foreach ($this->usersOf([$task->assignee_id]) as $user) {
                        $logged = DB::table('task_reminder_logs')->insertOrIgnore([
                            'task_id' => $task->id,
                            'user_id' => $user->id,
                            'kind' => $kind,
                            'due_date' => $task->due_date->toDateString(),
                            'created_at' => now(),
                        ]);
                        if ($logged) {
                            $sent += $this->send($task, collect([$user]), $kind, ['due_date' => $task->due_date->toDateString()], fromSystem: true);
                        }
                    }
                }
            });

        return $sent;
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string, mixed>  $details
     */
    private function send(Task $task, Collection $users, string $kind, array $details = [], bool $fromSystem = false): int
    {
        $actor = $fromSystem ? null : auth('api')->user();
        $setting = TaskNotification::SETTING_FOR[$kind] ?? $kind;

        $recipients = $users
            ->filter(fn (User $user) => $user->is_active
                && $user->id !== $actor?->id
                && ! in_array($setting, $user->notification_preferences['off'] ?? [], true)
                && Task::accessible($user)->whereKey($task->id)->exists())
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TaskNotification($task, $kind, $actor, $details));
        }

        return $recipients->count();
    }

    /**
     * Users behind the given employees.
     *
     * @param  array<int, int|null>  $employeeIds
     * @return Collection<int, User>
     */
    private function usersOf(array $employeeIds): Collection
    {
        $employeeIds = array_values(array_unique(array_filter($employeeIds)));

        return $employeeIds ? User::whereIn('employee_id', $employeeIds)->get() : collect();
    }

    /**
     * The creator and everyone named on the task.
     *
     * @return Collection<int, User>
     */
    private function participants(Task $task): Collection
    {
        $employeeIds = [
            $task->assignee_id,
            $task->reviewer_id,
            ...$task->members()->pluck('employees.id')->all(),
            ...$task->followers()->pluck('employees.id')->all(),
        ];

        return User::where(fn ($query) => $query->whereKey($task->created_by ?? 0)
            ->orWhereIn('employee_id', array_values(array_unique(array_filter($employeeIds)))))
            ->get();
    }
}
