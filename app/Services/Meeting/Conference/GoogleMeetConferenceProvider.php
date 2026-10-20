<?php

namespace App\Services\Meeting\Conference;

use App\Models\Meeting\Meeting;
use App\Services\Meeting\Calendar\GoogleCalendarClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Google Meet calls as Google Calendar events with a Meet link. The calendar
 * client signs in as the organizer or the shared calendar user and invites
 * participants as event guests.
 *
 * External ids are "calendar-user#event-id", so later changes go to the
 * calendar the event was created on.
 */
final class GoogleMeetConferenceProvider implements ConferenceProvider
{
    public function __construct(private GoogleCalendarClient $calendar) {}

    public function key(): string
    {
        return 'google_meet';
    }

    public function label(): string
    {
        return 'Google Meet';
    }

    public function isConfigured(): bool
    {
        return $this->calendar->isConfigured();
    }

    public function create(Meeting $meeting): ConferenceDetails
    {
        [$calendarUser, $token] = $this->calendar->tokenForMeeting($meeting);
        $body = [
            ...$this->calendar->eventPayload($meeting, $calendarUser),
            'conferenceData' => ['createRequest' => [
                'requestId' => "meeting-{$meeting->id}-".Str::lower(Str::random(10)),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]],
        ];

        $response = $this->calendar->http($token)->post('calendars/primary/events?'.$this->query(), $body);
        if ($response->failed()) {
            throw ConferenceException::fromResponse('Google Meet', 'create', $response);
        }

        return $this->details($calendarUser, $token, $response);
    }

    public function update(Meeting $meeting, string $externalId): ConferenceDetails
    {
        [$calendarUser, $eventId] = $this->calendar->splitEventId($externalId);
        $token = $this->calendar->token($calendarUser);

        $response = $this->calendar->http($token)->patch('calendars/primary/events/'.rawurlencode($eventId).'?'.$this->query(), $this->calendar->eventPayload($meeting, $calendarUser));
        if (in_array($response->status(), [404, 410], true)) {
            return $this->create($meeting);
        }
        if ($response->failed()) {
            throw ConferenceException::fromResponse('Google Meet', 'update', $response);
        }

        return $this->details($calendarUser, $token, $response);
    }

    public function delete(Meeting $meeting, string $externalId): void
    {
        $this->calendar->deleteEvent($externalId);
    }

    /**
     * Google may finish adding the Meet link a moment after the event exists.
     */
    private function details(string $calendarUser, string $token, Response $response): ConferenceDetails
    {
        $event = $response->json();
        if (empty($event['hangoutLink']) && ($event['conferenceData']['createRequest']['status']['statusCode'] ?? null) === 'pending') {
            $again = $this->calendar->http($token)->get('calendars/primary/events/'.rawurlencode($event['id']));
            $event = $again->successful() ? $again->json() : $event;
        }

        $joinUrl = $event['hangoutLink'] ?? collect($event['conferenceData']['entryPoints'] ?? [])->firstWhere('entryPointType', 'video')['uri'] ?? null;
        if (! $joinUrl) {
            throw new ConferenceException('Google created the event but did not add a Meet link yet. Try again in a minute.');
        }

        return new ConferenceDetails(
            externalId: $this->calendar->joinEventId($calendarUser, $event['id']),
            joinUrl: $joinUrl,
            hostUrl: $event['htmlLink'] ?? null,
        );
    }

    private function query(): string
    {
        return http_build_query(['conferenceDataVersion' => 1, 'sendUpdates' => $this->calendar->sendUpdates()]);
    }
}
