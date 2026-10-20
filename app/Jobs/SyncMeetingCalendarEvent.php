<?php

namespace App\Jobs;

use App\Models\Meeting\Meeting;
use App\Services\Meeting\Calendar\GoogleCalendarClient;
use App\Services\Meeting\Conference\ConferenceException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Keeps a meeting's Google Calendar event in line with the meeting: creates
 * it, updates its title, time, place and guests, and removes it when the
 * meeting is cancelled or switches to Google Meet (whose call is an event of
 * its own). Failures are kept on the meeting for the organizer to retry; the
 * meeting itself is never undone.
 */
class SyncMeetingCalendarEvent implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $meetingId) {}

    public function handle(GoogleCalendarClient $calendar): void
    {
        // One sync per meeting at a time, so an event is never created twice.
        Cache::lock("meeting-calendar:{$this->meetingId}", 60)->block(20, fn () => $this->sync($calendar));
    }

    private function sync(GoogleCalendarClient $calendar): void
    {
        $meeting = Meeting::with('organizer:id,name,email')->find($this->meetingId);
        if (! $meeting || ! $calendar->syncsMeetings()) {
            return;
        }

        $wanted = $meeting->needsCalendarEvent();
        // Past meetings keep the event they had, for the record.
        if ($wanted && $meeting->ends_at->isPast()) {
            if ($meeting->calendar_status === Meeting::CALENDAR_PENDING) {
                $meeting->forceFill(['calendar_status' => $meeting->calendar_event_id ? Meeting::CALENDAR_SYNCED : null])->saveQuietly();
            }

            return;
        }

        try {
            if (! $wanted) {
                if ($meeting->calendar_event_id) {
                    $calendar->deleteEvent($meeting->calendar_event_id);
                }
                $meeting->forceFill([
                    'calendar_event_id' => null,
                    'calendar_event_url' => null,
                    'calendar_status' => null,
                    'calendar_error' => null,
                    'calendar_synced_at' => now(),
                ])->saveQuietly();

                return;
            }

            $event = $meeting->calendar_event_id
                ? $calendar->updateEvent($meeting, $meeting->calendar_event_id)
                : $calendar->createEvent($meeting);

            $meeting->forceFill([
                'calendar_event_id' => $event['id'],
                'calendar_event_url' => $event['url'],
                'calendar_status' => Meeting::CALENDAR_SYNCED,
                'calendar_error' => null,
                'calendar_synced_at' => now(),
            ])->saveQuietly();
        } catch (ConferenceException|ConnectionException $exception) {
            $message = $exception instanceof ConnectionException
                ? 'Could not reach Google Calendar. Try again in a moment.'
                : $exception->getMessage();
            Log::warning('Meeting calendar sync failed.', ['meeting_id' => $meeting->id, 'error' => $exception->getMessage()]);

            $meeting->forceFill([
                'calendar_status' => Meeting::CALENDAR_FAILED,
                'calendar_error' => Str::limit($message, 490),
                'calendar_synced_at' => now(),
            ])->saveQuietly();
        }
    }
}
