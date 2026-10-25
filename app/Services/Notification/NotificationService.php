<?php

namespace App\Services\Notification;

use App\Models\Meeting\Meeting;
use App\Models\Task\Task;
use App\Models\User;
use App\Notifications\Meeting\MeetingActionNotification;
use App\Notifications\Meeting\MeetingRequestNotification;
use App\Notifications\Task\TaskNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The signed-in user's own in-app notifications. Task details are shown only
 * while the user can still open the task, so a notice never outlives access.
 */
final class NotificationService
{
    public function getAllNotification(array $data): LengthAwarePaginator
    {
        $user = $this->user();
        $notifications = $user->notifications()
            ->when(($data['filter'] ?? null) === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->paginate($data['paginate'] ?? 20);

        $taskIds = $notifications->getCollection()->pluck('data.task.id')->filter()->unique()->values()->all();
        $visible = $taskIds ? Task::accessible($user)->whereIn('tasks.id', $taskIds)->pluck('tasks.id')->all() : [];
        $meetingIds = $notifications->getCollection()->pluck('data.meeting.id')->filter()->unique()->values()->all();
        $visibleMeetings = $meetingIds ? Meeting::accessible($user)->whereIn('meetings.id', $meetingIds)->pluck('meetings.id')->all() : [];
        $notifications->getCollection()->each(function (DatabaseNotification $notification) use ($visible, $visibleMeetings) {
            $taskId = $notification->data['task']['id'] ?? null;
            $meetingId = $notification->data['meeting']['id'] ?? null;
            $notification->setAttribute('is_accessible', ($taskId === null || in_array($taskId, $visible, true))
                && ($meetingId === null || in_array($meetingId, $visibleMeetings, true)));
        });

        return $notifications;
    }

    public function unreadCount(): int
    {
        return $this->user()->unreadNotifications()->count();
    }

    public function markRead(string $id): int
    {
        $this->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return $this->unreadCount();
    }

    public function markAllRead(): int
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);

        return 0;
    }

    /**
     * @return array<int, array{kind: string, label: string, enabled: bool}>
     */
    public function preferences(): array
    {
        $off = $this->user()->notification_preferences['off'] ?? [];

        return collect([...TaskNotification::KINDS, ...MeetingActionNotification::KINDS, ...MeetingRequestNotification::KINDS])
            ->map(fn (string $label, string $kind) => ['kind' => $kind, 'label' => $label, 'enabled' => ! in_array($kind, $off, true)])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, bool>  $settings  kind => enabled
     * @return array<int, array{kind: string, label: string, enabled: bool}>
     */
    public function updatePreferences(array $settings): array
    {
        $user = $this->user();
        $off = collect($user->notification_preferences['off'] ?? []);
        foreach ($settings as $kind => $enabled) {
            $off = $enabled ? $off->reject(fn ($item) => $item === $kind) : $off->push($kind);
        }

        $user->forceFill(['notification_preferences' => ['off' => $off->unique()->values()->all()]])->save();

        return $this->preferences();
    }

    private function user(): User
    {
        return auth('api')->user();
    }
}
