<?php

namespace App\Services\Meeting\Calendar;

use App\Services\Meeting\Conference\ConferenceException;
use Illuminate\Http\Client\Response;

/**
 * A Google Calendar call that failed, with a message fit to show the
 * organizer. It is also a conference error, because Google Meet calls are
 * calendar events.
 */
class GoogleCalendarException extends ConferenceException
{
    public static function fromCalendarResponse(string $action, Response $response): self
    {
        $detail = $response->json('error.message') ?? $response->json('error_description') ?? $response->json('error');

        return new self(trim("Google Calendar could not {$action} (HTTP {$response->status()}). ".(is_string($detail) ? $detail : '')));
    }
}
