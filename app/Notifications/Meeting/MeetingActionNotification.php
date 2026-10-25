<?php

namespace App\Notifications\Meeting;

use App\Models\Meeting\MeetingActionItem;
use Illuminate\Notifications\Notification;

/**
 * In-app notice that a meeting action item is overdue: to its owner first,
 * then, at a later level, to the people who run the meeting and the owner's
 * department heads. Sent only to people who can open the meeting; the list
 * re-checks that before showing the details.
 */
class MeetingActionNotification extends Notification
{
    public const OVERDUE = 'action_overdue';

    public const ESCALATED = 'action_escalated';

    /**
     * Kinds a user can switch off, with the label shown in their settings.
     */
    public const KINDS = [
        self::OVERDUE => 'My meeting action items are overdue',
        self::ESCALATED => 'Overdue action items escalated to me',
    ];

    public function __construct(
        public MeetingActionItem $item,
        public string $kind,
        public int $level,
        public int $daysOverdue,
        public string $dueDate,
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
        $meeting = $this->item->meeting;

        return [
            'kind' => $this->kind,
            'meeting' => ['id' => $meeting->id, 'code' => $meeting->code, 'title' => $meeting->title],
            'action_item' => ['id' => $this->item->id, 'title' => $this->item->title],
            'actor' => null,
            'details' => [
                'level' => $this->level,
                'days_overdue' => $this->daysOverdue,
                'due_date' => $this->dueDate,
                'owner' => $this->item->assignee?->name,
                'deferrals' => $this->item->deferral_count,
            ],
        ];
    }
}
