<?php

namespace App\Services\Meeting\Conference;

/**
 * The video call providers meetings may use.
 */
final class ConferenceManager
{
    /**
     * @var array<string, ConferenceProvider>
     */
    private array $providers;

    public function __construct(ZoomConferenceProvider $zoom, GoogleMeetConferenceProvider $googleMeet)
    {
        $this->providers = [$zoom->key() => $zoom, $googleMeet->key() => $googleMeet];
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->providers);
    }

    public function get(string $key): ConferenceProvider
    {
        return $this->providers[$key] ?? throw new ConferenceException("Unknown video call provider: {$key}.");
    }

    public function isAvailable(?string $key): bool
    {
        return $key !== null && isset($this->providers[$key]) && $this->providers[$key]->isConfigured();
    }

    /**
     * @return array<int, array{value: string, title: string, configured: bool}>
     */
    public function options(): array
    {
        return array_values(array_map(fn (ConferenceProvider $provider) => [
            'value' => $provider->key(),
            'title' => $provider->label(),
            'configured' => $provider->isConfigured(),
        ], $this->providers));
    }
}
