<?php

namespace App\Services\Meeting\Calendar;

use App\Models\Meeting\Meeting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Calendar events for meetings, created by a Workspace service account
 * acting as the organizer (domain-wide delegation) or, when that is not
 * allowed, as the shared calendar user. Participants are invited as guests,
 * so the meeting shows up in their own calendars.
 *
 * Event ids are stored as "calendar-user#event-id", so later changes go to
 * the calendar the event was created on.
 */
final class GoogleCalendarClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    public function isConfigured(): bool
    {
        return $this->credentials() !== null
            && (config('services.google_meet.as_organizer') || filled(config('services.google_meet.calendar_user')));
    }

    /**
     * Whether every meeting, not only Google Meet calls, gets a calendar event.
     */
    public function syncsMeetings(): bool
    {
        return (bool) config('services.google_meet.sync_all_meetings') && $this->isConfigured();
    }

    /**
     * @return array{id: string, url: string|null}
     *
     * @throws GoogleCalendarException
     */
    public function createEvent(Meeting $meeting): array
    {
        [$calendarUser, $token] = $this->tokenForMeeting($meeting);
        $response = $this->http($token)->post('calendars/primary/events?'.http_build_query(['sendUpdates' => $this->sendUpdates()]), $this->eventPayload($meeting, $calendarUser));
        if ($response->failed()) {
            throw GoogleCalendarException::fromCalendarResponse('add the meeting', $response);
        }

        return ['id' => $this->joinEventId($calendarUser, $response->json('id')), 'url' => $response->json('htmlLink')];
    }

    /**
     * Brings the event in line with the meeting, or creates it again when it
     * was removed in Google Calendar.
     *
     * @return array{id: string, url: string|null}
     *
     * @throws GoogleCalendarException
     */
    public function updateEvent(Meeting $meeting, string $eventId): array
    {
        [$calendarUser, $googleId] = $this->splitEventId($eventId);
        $response = $this->http($this->token($calendarUser))
            ->patch('calendars/primary/events/'.rawurlencode($googleId).'?'.http_build_query(['sendUpdates' => $this->sendUpdates()]), $this->eventPayload($meeting, $calendarUser));
        if (in_array($response->status(), [404, 410], true)) {
            return $this->createEvent($meeting);
        }
        if ($response->failed()) {
            throw GoogleCalendarException::fromCalendarResponse('update the meeting', $response);
        }

        return ['id' => $eventId, 'url' => $response->json('htmlLink')];
    }

    /**
     * Removes the event and tells its guests. An event that is already gone counts as removed.
     *
     * @throws GoogleCalendarException
     */
    public function deleteEvent(string $eventId): void
    {
        [$calendarUser, $googleId] = $this->splitEventId($eventId);
        $response = $this->http($this->token($calendarUser))
            ->delete('calendars/primary/events/'.rawurlencode($googleId).'?'.http_build_query(['sendUpdates' => $this->sendUpdates()]));
        if ($response->failed() && ! in_array($response->status(), [404, 410], true)) {
            throw GoogleCalendarException::fromCalendarResponse('remove the meeting', $response);
        }
    }

    /**
     * The event's title, time, place and guests. The calendar's own user is
     * the event's organizer, so it is not invited again.
     *
     * @return array<string, mixed>
     */
    public function eventPayload(Meeting $meeting, ?string $calendarUser = null): array
    {
        $calendarUser ??= $this->calendarUsers($meeting)[0] ?? null;
        $guests = $meeting->participants()->with('employee:id,email')->get()
            ->pluck('employee.email')
            ->filter(fn ($email) => filled($email) && strcasecmp($email, (string) $calendarUser) !== 0)
            ->unique()
            ->map(fn (string $email) => ['email' => $email])
            ->values()
            ->all();

        // A Meet event shows its own join button; other calls go in the description.
        $joinUrl = $meeting->conference_provider !== 'google_meet' ? $meeting->online_url : null;

        return [
            'summary' => Str::limit($meeting->title, 250),
            'description' => implode("\n\n", array_filter([
                $meeting->purpose,
                $meeting->objectives,
                $joinUrl ? "Join: {$joinUrl}" : null,
                'Meeting page: '.config('app.frontend_url').'/meeting/meeting/'.$meeting->id,
            ])),
            'location' => $meeting->location,
            'start' => ['dateTime' => $meeting->starts_at->setTimezone($meeting->timezone)->toIso8601String(), 'timeZone' => $meeting->timezone],
            'end' => ['dateTime' => $meeting->ends_at->setTimezone($meeting->timezone)->toIso8601String(), 'timeZone' => $meeting->timezone],
            'attendees' => $guests,
            'guestsCanModify' => false,
            // Only guests see the details of a confidential meeting, even on a shared calendar.
            'visibility' => $meeting->visibility === Meeting::VISIBILITY_CONFIDENTIAL ? 'private' : 'default',
        ];
    }

    public function sendUpdates(): string
    {
        return in_array(config('services.google_meet.send_updates'), ['all', 'externalOnly', 'none'], true)
            ? config('services.google_meet.send_updates')
            : 'all';
    }

    public function joinEventId(string $calendarUser, string $googleId): string
    {
        return "{$calendarUser}#{$googleId}";
    }

    /**
     * @return array{0: string, 1: string}
     *
     * @throws GoogleCalendarException
     */
    public function splitEventId(string $eventId): array
    {
        $parts = explode('#', $eventId, 2);
        if (count($parts) !== 2) {
            throw new GoogleCalendarException('This Google Calendar event was saved in an unknown format.');
        }

        return $parts;
    }

    /**
     * Acts as the organizer when the Workspace allows it, else as the shared calendar user.
     *
     * @return array{0: string, 1: string}
     *
     * @throws GoogleCalendarException
     */
    public function tokenForMeeting(Meeting $meeting): array
    {
        $users = $this->calendarUsers($meeting);
        if (! $users) {
            throw new GoogleCalendarException('Google Calendar has no calendar for this meeting. Give the organizer an email or set GOOGLE_MEET_CALENDAR_USER.');
        }

        $last = null;
        foreach ($users as $user) {
            try {
                return [$user, $this->token($user)];
            } catch (GoogleCalendarException $exception) {
                $last = $exception;
            }
        }

        throw $last;
    }

    public function http(string $token): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.google_meet.calendar_url'), '/').'/')
            ->withToken($token)
            ->acceptJson()
            ->timeout(15);
    }

    /**
     * A signed JWT exchanged for an access token that acts as the given user.
     *
     * @throws GoogleCalendarException
     */
    public function token(string $user): string
    {
        $credentials = $this->credentials() ?? throw new GoogleCalendarException('Google Calendar credentials are not set.');
        $cacheKey = 'conference:google_meet:token:'.md5($credentials['client_email'].'|'.$user);
        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $now = time();
        $segments = [
            $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'sub' => $user,
                'scope' => self::SCOPE,
                'aud' => config('services.google_meet.token_url'),
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new GoogleCalendarException('The Google private key could not sign the request.');
        }
        $segments[] = $this->base64Url($signature);

        $response = Http::asForm()->timeout(15)->post(config('services.google_meet.token_url'), [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => implode('.', $segments),
        ]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw GoogleCalendarException::fromCalendarResponse('sign in', $response);
        }

        Cache::put($cacheKey, $response->json('access_token'), max(60, (int) $response->json('expires_in', 3600) - 120));

        return $response->json('access_token');
    }

    /**
     * @return array<int, string>
     */
    private function calendarUsers(Meeting $meeting): array
    {
        return array_values(array_unique(array_filter([
            config('services.google_meet.as_organizer') ? $meeting->organizer?->email : null,
            config('services.google_meet.calendar_user'),
        ])));
    }

    /**
     * The service account key: a path to its JSON file, or the JSON itself.
     *
     * @return array{client_email: string, private_key: string}|null
     */
    private function credentials(): ?array
    {
        $value = config('services.google_meet.credentials');
        if (blank($value)) {
            return null;
        }

        $json = is_file($value) ? file_get_contents($value) : $value;
        $data = json_decode((string) $json, true);

        return is_array($data) && filled($data['client_email'] ?? null) && filled($data['private_key'] ?? null)
            ? ['client_email' => $data['client_email'], 'private_key' => $data['private_key']]
            : null;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
