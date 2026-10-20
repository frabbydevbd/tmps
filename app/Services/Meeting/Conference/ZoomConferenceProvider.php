<?php

namespace App\Services\Meeting\Conference;

use App\Models\Meeting\Meeting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Zoom meetings through a Server-to-Server OAuth app. The organizer hosts
 * when they have a user in the Zoom account; otherwise the configured host.
 */
final class ZoomConferenceProvider implements ConferenceProvider
{
    /**
     * Zoom's error code for a user that is not in the account.
     */
    private const USER_NOT_FOUND = 1001;

    private const MEETING_NOT_FOUND = 3001;

    public function key(): string
    {
        return 'zoom';
    }

    public function label(): string
    {
        return 'Zoom';
    }

    public function isConfigured(): bool
    {
        $config = config('services.zoom');

        return filled($config['account_id']) && filled($config['client_id']) && filled($config['client_secret'])
            && ($config['host_as_organizer'] || filled($config['host_email']));
    }

    public function create(Meeting $meeting): ConferenceDetails
    {
        $body = [...$this->payload($meeting), 'type' => 2, 'settings' => ['join_before_host' => false, 'waiting_room' => true]];

        $hosts = $this->hostCandidates($meeting);
        if (! $hosts) {
            throw new ConferenceException('Zoom has no host for this meeting. Give the organizer an email or set ZOOM_HOST_EMAIL.');
        }

        foreach ($hosts as $index => $host) {
            $response = $this->client()->post('users/'.rawurlencode($host).'/meetings', $body);
            // The organizer is not a Zoom user: fall back to the shared host.
            if ($response->status() === 404 && $response->json('code') === self::USER_NOT_FOUND && $index !== array_key_last($hosts)) {
                continue;
            }
            if ($response->failed()) {
                throw ConferenceException::fromResponse('Zoom', 'create', $response);
            }

            return $this->details($response);
        }

        throw new ConferenceException('Zoom could not create the call.');
    }

    public function update(Meeting $meeting, string $externalId): ConferenceDetails
    {
        $response = $this->client()->patch('meetings/'.rawurlencode($externalId), $this->payload($meeting));
        if ($this->isMissingMeeting($response)) {
            return $this->create($meeting);
        }
        if ($response->failed()) {
            throw ConferenceException::fromResponse('Zoom', 'update', $response);
        }

        // An update returns no body; read the links back.
        $current = $this->client()->get('meetings/'.rawurlencode($externalId));
        if ($current->failed()) {
            throw ConferenceException::fromResponse('Zoom', 'read', $current);
        }

        return $this->details($current);
    }

    public function delete(Meeting $meeting, string $externalId): void
    {
        $response = $this->client()->delete('meetings/'.rawurlencode($externalId));
        if ($response->failed() && ! $this->isMissingMeeting($response)) {
            throw ConferenceException::fromResponse('Zoom', 'remove', $response);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Meeting $meeting): array
    {
        return [
            'topic' => Str::limit($meeting->title, 195),
            'agenda' => Str::limit(trim(implode("\n\n", array_filter([$meeting->purpose, $meeting->objectives]))), 1900),
            'start_time' => $meeting->starts_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $meeting->durationMinutes(),
            'timezone' => $meeting->timezone,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function hostCandidates(Meeting $meeting): array
    {
        return array_values(array_unique(array_filter([
            config('services.zoom.host_as_organizer') ? $meeting->organizer?->email : null,
            config('services.zoom.host_email'),
        ])));
    }

    private function details(Response $response): ConferenceDetails
    {
        return new ConferenceDetails(
            externalId: (string) $response->json('id'),
            joinUrl: (string) $response->json('join_url'),
            hostUrl: $response->json('start_url'),
            passcode: $response->json('password'),
        );
    }

    private function isMissingMeeting(Response $response): bool
    {
        return $response->status() === 404 && in_array($response->json('code'), [self::MEETING_NOT_FOUND, null], true);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.zoom.base_url'), '/').'/')
            ->withToken($this->token())
            ->acceptJson()
            ->timeout(15);
    }

    /**
     * Account tokens last an hour; reuse one until shortly before it expires.
     */
    private function token(): string
    {
        $config = config('services.zoom');
        $cacheKey = 'conference:zoom:token:'.md5($config['account_id'].$config['client_id']);

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $response = Http::asForm()
            ->withBasicAuth($config['client_id'], $config['client_secret'])
            ->timeout(15)
            ->post($config['oauth_url'], ['grant_type' => 'account_credentials', 'account_id' => $config['account_id']]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw ConferenceException::fromResponse('Zoom', 'sign in to', $response);
        }

        Cache::put($cacheKey, $response->json('access_token'), max(60, (int) $response->json('expires_in', 3600) - 120));

        return $response->json('access_token');
    }
}
