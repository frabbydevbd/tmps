<?php

namespace App\Notifications\Meeting;

use App\Models\Meeting\Meeting;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation, update, cancellation or reminder for one meeting (or the first
 * occurrence of a series), sent to participants who have a user account.
 */
class MeetingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const INVITED = 'invited';

    public const UPDATED = 'updated';

    public const CANCELLED = 'cancelled';

    public const REMINDER = 'reminder';

    /**
     * Asked to a meeting that is set up only once confirmed.
     */
    public const REQUESTED = 'requested';

    /**
     * A request was confirmed: it is now on the calendar.
     */
    public const CONFIRMED = 'confirmed';

    /**
     * @var array{id: int, code: ?string, title: string, starts_at: string, ends_at: string, timezone: string, location: ?string, online_url: ?string}
     */
    public array $meeting;

    public function __construct(Meeting $meeting, public string $kind, public ?string $note = null, public bool $isSeries = false)
    {
        $this->meeting = [
            'id' => $meeting->id,
            'code' => $meeting->code,
            'title' => $meeting->title,
            'starts_at' => $meeting->starts_at->toIso8601String(),
            'ends_at' => $meeting->ends_at->toIso8601String(),
            'timezone' => $meeting->timezone,
            'location' => $meeting->location,
            'online_url' => $meeting->online_url,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $startsAt = CarbonImmutable::parse($this->meeting['starts_at'])->setTimezone($this->meeting['timezone']);
        $endsAt = CarbonImmutable::parse($this->meeting['ends_at'])->setTimezone($this->meeting['timezone']);
        $when = $startsAt->format('D j M Y, H:i').'–'.$endsAt->format('H:i').' ('.$this->meeting['timezone'].')';
        $title = $this->meeting['title'];

        $mail = (new MailMessage)
            ->subject(match ($this->kind) {
                self::INVITED => "Invitation: {$title}",
                self::REQUESTED => "Meeting request: {$title}",
                self::CONFIRMED => "Confirmed: {$title}",
                self::UPDATED => "Updated: {$title}",
                self::CANCELLED => "Cancelled: {$title}",
                default => "Starting soon: {$title}",
            })
            ->greeting('Hi '.$notifiable->name.',')
            ->line(match ($this->kind) {
                self::INVITED => $this->isSeries ? 'You are invited to a recurring meeting. The first one is:' : 'You are invited to a meeting:',
                self::REQUESTED => ($this->isSeries ? 'You are asked to a recurring meeting, starting with:' : 'You are asked to a meeting:').' open it to accept or decline. It is added to calendars once it is confirmed.',
                self::CONFIRMED => $this->isSeries ? 'This recurring meeting is confirmed and on your calendar, starting with:' : 'This meeting is confirmed and on your calendar:',
                self::UPDATED => 'A meeting you are invited to has changed:',
                self::CANCELLED => $this->isSeries ? 'These meetings have been cancelled, starting with:' : 'This meeting has been cancelled:',
                default => 'Your meeting starts soon:',
            })
            ->line("**{$title}** · {$when}");

        if ($this->meeting['location']) {
            $mail->line('Where: '.$this->meeting['location']);
        }
        if ($this->meeting['online_url']) {
            $mail->line('Join online: '.$this->meeting['online_url']);
        }
        if ($this->note) {
            $mail->line('Note: '.$this->note);
        }

        return $mail->action('Open meeting', config('app.frontend_url').'/meeting/meeting/'.$this->meeting['id']);
    }
}
