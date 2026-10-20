<?php

namespace App\Jobs;

use App\Services\Meeting\Calendar\GoogleCalendarClient;
use App\Services\Meeting\Conference\ConferenceException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Removes the Google Calendar event of a meeting that was deleted, such as an
 * occurrence a changed recurrence rule no longer produces.
 */
class RemoveMeetingCalendarEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $eventId) {}

    public function handle(GoogleCalendarClient $calendar): void
    {
        try {
            $calendar->deleteEvent($this->eventId);
        } catch (ConferenceException|ConnectionException $exception) {
            Log::warning('Removing a deleted meeting\'s calendar event failed.', [
                'event_id' => $this->eventId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
