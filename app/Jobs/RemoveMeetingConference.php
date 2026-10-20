<?php

namespace App\Jobs;

use App\Models\Meeting\Meeting;
use App\Services\Meeting\Conference\ConferenceException;
use App\Services\Meeting\Conference\ConferenceManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Removes the video call of a meeting that was deleted, such as an
 * occurrence a changed recurrence rule no longer produces.
 */
class RemoveMeetingConference implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $provider, public string $externalId) {}

    public function handle(ConferenceManager $conferences): void
    {
        try {
            $conferences->get($this->provider)->delete(new Meeting, $this->externalId);
        } catch (ConferenceException|ConnectionException $exception) {
            Log::warning('Removing a deleted meeting\'s video call failed.', [
                'provider' => $this->provider,
                'external_id' => $this->externalId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
