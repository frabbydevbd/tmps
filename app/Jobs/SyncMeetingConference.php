<?php

namespace App\Jobs;

use App\Models\Meeting\Meeting;
use App\Observers\MeetingObserver;
use App\Services\Meeting\Conference\ConferenceException;
use App\Services\Meeting\Conference\ConferenceManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Brings a meeting's video call in line with the meeting: creates it, updates
 * its title, time and guests, moves it to another provider, or removes it
 * when the meeting is cancelled or no longer wants one. Failures are kept on
 * the meeting for the organizer to retry; the meeting itself is never undone.
 */
class SyncMeetingConference implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $meetingId) {}

    public function handle(ConferenceManager $conferences): void
    {
        // One sync per meeting at a time, so a call is never created twice.
        Cache::lock("meeting-conference:{$this->meetingId}", 60)->block(20, fn () => $this->sync($conferences));
    }

    private function sync(ConferenceManager $conferences): void
    {
        $meeting = Meeting::with('organizer:id,name,email')->find($this->meetingId);
        if (! $meeting) {
            return;
        }

        $isCancelled = $meeting->status === Meeting::STATUS_CANCELLED;
        // A request is not confirmed yet, so it has no call to create.
        if ($meeting->isRequested() && ! $meeting->conference_external_id) {
            return;
        }
        // Past meetings keep the call they had, for the record.
        if (! $isCancelled && $meeting->ends_at->isPast()) {
            return;
        }

        $wanted = $isCancelled ? null : $meeting->conference_provider;
        $providerKey = $wanted ?? $meeting->conference_external_provider;

        try {
            if ($meeting->conference_external_provider && $meeting->conference_external_provider !== $wanted) {
                $conferences->get($meeting->conference_external_provider)->delete($meeting, $meeting->conference_external_id);
                $meeting->forceFill([
                    'conference_external_provider' => null,
                    'conference_external_id' => null,
                    'conference_host_url' => null,
                    'conference_passcode' => null,
                    'conference_status' => $wanted ? Meeting::CONFERENCE_PENDING : null,
                    'conference_error' => null,
                    'conference_synced_at' => now(),
                    // A cancelled meeting should not point at a call that is gone.
                    ...($isCancelled ? ['online_url' => null] : []),
                ])->saveQuietly();
            }

            if (! $wanted) {
                return;
            }

            if (! $conferences->isAvailable($wanted)) {
                throw new ConferenceException($conferences->get($wanted)->label().' is not set up yet. Ask an administrator to add its credentials.');
            }

            $provider = $conferences->get($wanted);
            $details = $meeting->conference_external_id
                ? $provider->update($meeting, $meeting->conference_external_id)
                : $provider->create($meeting);

            $meeting->forceFill([
                'online_url' => $details->joinUrl,
                'conference_external_provider' => $wanted,
                'conference_external_id' => $details->externalId,
                'conference_host_url' => $details->hostUrl,
                'conference_passcode' => $details->passcode,
                'conference_status' => Meeting::CONFERENCE_READY,
                'conference_error' => null,
                'conference_synced_at' => now(),
            ])->saveQuietly();

            // The calendar event shows the join link, which only exists now.
            if ($meeting->wasChanged('online_url')) {
                MeetingObserver::queueCalendarSync($meeting);
            }
        } catch (ConferenceException|ConnectionException $exception) {
            $message = $exception instanceof ConnectionException
                ? 'Could not reach '.($providerKey ? $conferences->get($providerKey)->label() : 'the video call provider').'. Try again in a moment.'
                : $exception->getMessage();
            Log::warning('Meeting video call sync failed.', ['meeting_id' => $meeting->id, 'provider' => $providerKey, 'error' => $exception->getMessage()]);

            $meeting->forceFill([
                'conference_status' => Meeting::CONFERENCE_FAILED,
                'conference_error' => Str::limit($message, 490),
                'conference_synced_at' => now(),
            ])->saveQuietly();
        }
    }
}
