<?php

namespace App\Services\Setting;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Meeting\Calendar\GoogleCalendarClient;
use App\Services\Meeting\Calendar\GoogleCalendarException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Checks that the saved credentials of an integration actually work, using
 * the values currently in config. Each check returns a message for the admin
 * or throws an ApiException explaining what failed.
 */
final class IntegrationConnectionTester
{
    public function __construct(protected GoogleCalendarClient $googleCalendar) {}

    /**
     * @param  array{email?: string|null}  $data
     */
    public function test(string $groupKey, array $data, User $user): string
    {
        return match (config("integrations.{$groupKey}.test")) {
            'mail' => $this->mail($data['email'] ?? $user->email),
            'zoom' => $this->zoom(),
            'googleMeet' => $this->googleMeet($data['email'] ?? null, $user),
            'slack' => $this->slack(),
            default => throw new ApiException('This integration has no connection test.', 422),
        };
    }

    private function mail(string $recipient): string
    {
        $this->requireFilled('mail', ['mail.mailers.smtp.host' => 'SMTP host', 'mail.from.address' => 'From address']);

        try {
            Mail::raw(
                'This is a test email from the '.config('app.name').' integration settings. If you can read it, email delivery works.',
                fn ($message) => $message->to($recipient)->subject(config('app.name').' test email')
            );
        } catch (Throwable $exception) {
            throw new ApiException('The test email could not be sent: '.$exception->getMessage(), 422);
        }

        return config('mail.default') === 'log'
            ? "Delivery is set to log only, so the test email to {$recipient} was written to the log instead of sent."
            : "A test email was sent to {$recipient}.";
    }

    private function zoom(): string
    {
        $this->requireFilled('zoom', [
            'services.zoom.account_id' => 'Account ID',
            'services.zoom.client_id' => 'Client ID',
            'services.zoom.client_secret' => 'Client secret',
        ]);

        $response = Http::asForm()
            ->withBasicAuth(config('services.zoom.client_id'), config('services.zoom.client_secret'))
            ->timeout(15)
            ->post(config('services.zoom.oauth_url'), [
                'grant_type' => 'account_credentials',
                'account_id' => config('services.zoom.account_id'),
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            $reason = $response->json('reason') ?? $response->json('error') ?? 'no details';

            throw new ApiException("Zoom refused the credentials (HTTP {$response->status()}): {$reason}.", 422);
        }

        return 'Connected to Zoom.';
    }

    private function googleMeet(?string $calendarUser, User $user): string
    {
        $this->requireFilled('google_meet', ['services.google_meet.credentials' => 'Service account key']);

        $calendarUser ??= config('services.google_meet.calendar_user') ?: $user->email;

        try {
            $this->googleCalendar->token($calendarUser);
        } catch (GoogleCalendarException $exception) {
            throw new ApiException($exception->getMessage(), 422);
        }

        return "Connected to Google Calendar as {$calendarUser}.";
    }

    private function slack(): string
    {
        $this->requireFilled('slack', ['logging.channels.slack.url' => 'Incoming webhook URL']);

        $response = Http::timeout(10)->post(config('logging.channels.slack.url'), [
            'text' => 'Test message from the '.config('app.name').' integration settings. Server error alerts will be posted here.',
        ]);

        if ($response->failed()) {
            throw new ApiException("Slack rejected the webhook (HTTP {$response->status()}): ".trim($response->body()), 422);
        }

        return 'A test message was posted to Slack.';
    }

    /**
     * @param  array<string, string>  $paths  config path => field label
     */
    private function requireFilled(string $groupKey, array $paths): void
    {
        $missing = collect($paths)->filter(fn (string $label, string $path) => blank(config($path)))->values();

        if ($missing->isNotEmpty()) {
            $label = config("integrations.{$groupKey}.label");

            $verb = $missing->count() === 1 ? 'is' : 'are';

            throw new ApiException("Save the {$label} settings first: ".$missing->implode(', ')." {$verb} missing.", 422);
        }
    }
}
