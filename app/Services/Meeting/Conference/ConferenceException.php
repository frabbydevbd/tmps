<?php

namespace App\Services\Meeting\Conference;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A provider call that failed, with a message fit to show the organizer.
 */
class ConferenceException extends RuntimeException
{
    public static function fromResponse(string $provider, string $action, Response $response): self
    {
        $detail = $response->json('message') ?? $response->json('error.message') ?? $response->json('error_description') ?? $response->json('error');

        return new self(trim("{$provider} could not {$action} the call (HTTP {$response->status()}). ".(is_string($detail) ? $detail : '')));
    }
}
