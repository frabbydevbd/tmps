<?php

namespace App\Notifications\Task;

use App\Models\Task\Task;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * In-app notice about a task. Sent only to people who can open the task at
 * the time; the list re-checks access before showing the task's details.
 */
class TaskNotification extends Notification
{
    public const ASSIGNED = 'assigned';

    public const REVIEW_REQUESTED = 'review_requested';

    public const MEMBER_ADDED = 'member_added';

    public const MENTIONED = 'mentioned';

    public const COMMENTED = 'commented';

    public const STATUS_CHANGED = 'status_changed';

    public const REVIEWED = 'reviewed';

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    /**
     * Kinds a user can switch off, with the label shown in their settings.
     */
    public const KINDS = [
        self::ASSIGNED => 'Assigned to me or asked to review',
        self::MEMBER_ADDED => 'Added as a supporting member',
        self::MENTIONED => '@mentions',
        self::COMMENTED => 'Comments and replies on my tasks',
        self::STATUS_CHANGED => 'Status changes on my tasks',
        self::REVIEWED => 'Review outcomes',
        self::DUE_SOON => 'Due tomorrow',
        self::OVERDUE => 'Overdue',
    ];

    /**
     * Kinds that follow another kind's setting.
     */
    public const SETTING_FOR = [
        self::REVIEW_REQUESTED => self::ASSIGNED,
    ];

    /**
     * @param  array<string, mixed>  $details  extra, kind-specific facts (status names, comment excerpt…)
     */
    public function __construct(
        public Task $task,
        public string $kind,
        public ?User $actor = null,
        public array $details = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'task' => ['id' => $this->task->id, 'code' => $this->task->code, 'title' => $this->task->title],
            'actor' => $this->actor ? ['id' => $this->actor->id, 'name' => $this->actor->name] : null,
            'details' => $this->details,
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return 'task.'.$this->kind;
    }
}
