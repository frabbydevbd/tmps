<?php

namespace App\Services\Meeting\Conference;

/**
 * What a provider reports about a call it created or updated.
 */
final readonly class ConferenceDetails
{
    public function __construct(
        public string $externalId,
        public string $joinUrl,
        public ?string $hostUrl = null,
        public ?string $passcode = null,
    ) {}
}
