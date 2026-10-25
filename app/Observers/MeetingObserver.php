<?php

namespace App\Observers;

use App\Jobs\RemoveMeetingCalendarEvent;
use App\Jobs\RemoveMeetingConference;
use App\Jobs\SyncMeetingCalendarEvent;
use App\Jobs\SyncMeetingConference;
use App\Models\Meeting\Meeting;
use App\Services\Meeting\Calendar\GoogleCalendarClient;

/**
 * Keeps each meeting's Zoom or Google Meet call and its Google Calendar
 * event in step with the meeting. Both are synced after the database
 * commits, so a slow or failing provider never blocks or undoes saving the
 * meeting.
 */
class MeetingObserver
{
    /**
     * Changes the call needs to know about.
     */
    private const SYNCED_FIELDS = ['conference_provider', 'title', 'purpose', 'objectives', 'location', 'starts_at', 'ends_at', 'timezone', 'status', 'organizer_id'];

    /**
     * Changes the calendar event needs to know about.
     */
    private const CALENDAR_FIELDS = [...self::SYNCED_FIELDS, 'online_url', 'visibility'];

    public function creating(Meeting $meeting): void
    {
        // The call's own link arrives with the sync.
        if ($meeting->conference_provider) {
            $meeting->online_url = null;
        }

        if ($meeting->needsCalendarEvent() && self::syncsCalendar()) {
            $meeting->calendar_status = Meeting::CALENDAR_PENDING;
        }
    }

    /**
     * A link created by a provider can only change through the sync; turning
     * the provider off drops it unless a new link is given at the same time.
     */
    public function updating(Meeting $meeting): void
    {
        if ($meeting->isDirty('conference_provider')) {
            if ($meeting->conference_provider || ! $meeting->isDirty('online_url')) {
                $meeting->online_url = null;
            }
        } elseif ($meeting->conference_external_provider && $meeting->isDirty('online_url')) {
            $meeting->online_url = $meeting->getOriginal('online_url');
        }

        if (self::calendarEventChanges($meeting, $meeting->isDirty(self::CALENDAR_FIELDS))) {
            $meeting->calendar_status = Meeting::CALENDAR_PENDING;
        }
    }

    public function created(Meeting $meeting): void
    {
        // A request gets its call and calendar event only once it is confirmed.
        if ($meeting->conference_provider && ! $meeting->isRequested()) {
            self::queueSync($meeting);
        }

        if ($meeting->calendar_status === Meeting::CALENDAR_PENDING) {
            self::queueCalendarSync($meeting);
        }
    }

    public function updated(Meeting $meeting): void
    {
        if (($meeting->conference_provider || $meeting->conference_external_provider) && $meeting->wasChanged(self::SYNCED_FIELDS)) {
            self::queueSync($meeting);
        }

        if (self::calendarEventChanges($meeting, $meeting->wasChanged(self::CALENDAR_FIELDS))) {
            self::queueCalendarSync($meeting);
        }
    }

    public function deleted(Meeting $meeting): void
    {
        if ($meeting->conference_external_provider && $meeting->conference_external_id) {
            RemoveMeetingConference::dispatch($meeting->conference_external_provider, $meeting->conference_external_id)->afterCommit();
        }

        if ($meeting->calendar_event_id) {
            RemoveMeetingCalendarEvent::dispatch($meeting->calendar_event_id)->afterCommit();
        }
    }

    public static function queueSync(Meeting $meeting): void
    {
        SyncMeetingConference::dispatch($meeting->id)->afterCommit();
    }

    /**
     * Brings the meeting's Google Calendar event up to date, for example
     * after its guests changed. Does nothing until Google is set up.
     */
    public static function queueCalendarSync(Meeting $meeting): void
    {
        if (($meeting->needsCalendarEvent() || $meeting->calendar_event_id) && self::syncsCalendar()) {
            SyncMeetingCalendarEvent::dispatch($meeting->id)->afterCommit();
        }
    }

    /**
     * A meeting that needs an event, or has one to update or remove, and changed in a way the event shows.
     */
    private static function calendarEventChanges(Meeting $meeting, bool $changed): bool
    {
        return $changed && ($meeting->needsCalendarEvent() || $meeting->calendar_event_id) && self::syncsCalendar();
    }

    private static function syncsCalendar(): bool
    {
        return app(GoogleCalendarClient::class)->syncsMeetings();
    }
}
