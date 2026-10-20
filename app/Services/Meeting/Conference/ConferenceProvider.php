<?php

namespace App\Services\Meeting\Conference;

use App\Models\Meeting\Meeting;

/**
 * A video call service that meetings can create calls on.
 */
interface ConferenceProvider
{
    public function key(): string;

    public function label(): string;

    /**
     * Whether the credentials it needs are set.
     */
    public function isConfigured(): bool;

    /**
     * @throws ConferenceException
     */
    public function create(Meeting $meeting): ConferenceDetails;

    /**
     * Bring the call in line with the meeting's title, time and people.
     *
     * @throws ConferenceException
     */
    public function update(Meeting $meeting, string $externalId): ConferenceDetails;

    /**
     * Remove the call. A call that no longer exists counts as removed.
     *
     * @throws ConferenceException
     */
    public function delete(Meeting $meeting, string $externalId): void;
}
