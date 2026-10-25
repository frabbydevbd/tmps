<?php

namespace App\Notifications\Meeting;

use App\Models\Meeting\Meeting;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * In-app notice about a meeting request: asked to one, an answer to yours,
 * everyone has answered, confirmed, closed, or about to start unconfirmed.
 * Only people taking part receive it; the list re-checks access before
 * showing the details.
 */
class MeetingRequestNotification extends Notification
{
    public const REQUESTED = 'meeting_request';

    public const ANSWERED = 'request_answered';

    public const ALL_ANSWERED = 'request_all_answered';

    public const CONFIRMED = 'meeting_confirmed';

    public const CLOSED = 'request_closed';

    public const UNCONFIRMED = 'request_unconfirmed';

    /**
     * Kinds a user can switch off, with the label shown in their settings.
     */
    public const KINDS = [
        self::REQUESTED => 'Meeting requests sent to me',
        self::ANSWERED => 'Answers to my meeting requests',
        self::CONFIRMED => 'Meeting requests confirmed or closed',
    ];

    /**
     * Kinds that follow another kind's setting.
     */
    public const SETTING_FOR = [
        self::ALL_ANSWERED => self::ANSWERED,
        self::UNCONFIRMED => self::ANSWERED,
        self::CLOSED => self::CONFIRMED,
    ];

    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public Meeting $meeting,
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
            'meeting' => [
                'id' => $this->meeting->id,
                'code' => $this->meeting->code,
                'title' => $this->meeting->title,
                'starts_at' => $this->meeting->starts_at->toIso8601String(),
                'timezone' => $this->meeting->timezone,
            ],
            'actor' => $this->actor ? ['id' => $this->actor->id, 'name' => $this->actor->name] : null,
            'details' => $this->details,
        ];
    }

    /**
     * Whether the user switched this kind off.
     */
    public static function isOff(User $user, string $kind): bool
    {
        return in_array(self::SETTING_FOR[$kind] ?? $kind, $user->notification_preferences['off'] ?? [], true);
    }
}
