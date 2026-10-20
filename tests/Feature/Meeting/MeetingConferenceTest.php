<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingSeries;
use App\Models\Organization\Company;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

const ZOOM_API = 'https://api.zoom.us/v2';
const GOOGLE_EVENTS = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-10-20 08:00:00');
    $this->seed(PermissionSeeder::class);
    $this->company = Company::factory()->create();
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'email' => 'organizer@acme.test']);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
    $this->guest = Employee::factory()->create(['company_id' => $this->company->id, 'email' => 'guest@acme.test']);

    config([
        'services.zoom.account_id' => 'acct',
        'services.zoom.client_id' => 'client',
        'services.zoom.client_secret' => 'secret',
        'services.zoom.host_email' => 'host@acme.test',
        'services.zoom.host_as_organizer' => true,
    ]);
    $this->zoomMeetingId = 900;
});

/**
 * A fake Zoom account: hands out tokens and numbered meetings.
 */
function fakeZoom(array $overrides = []): void
{
    // Overrides come first so they match before the general stubs, and replace any with the same pattern.
    Http::fake($overrides + [
        'zoom.us/oauth/token' => Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600]),
        'api.zoom.us/v2/users/*/meetings' => function () {
            $id = ++test()->zoomMeetingId;

            return Http::response(['id' => $id, 'join_url' => "https://zoom.us/j/{$id}", 'start_url' => "https://zoom.us/s/{$id}?zak=secret", 'password' => 'pass'.$id], 201);
        },
        'api.zoom.us/v2/meetings/*' => function (Request $request) {
            $id = (int) basename(parse_url($request->url(), PHP_URL_PATH));

            return match ($request->method()) {
                'PATCH', 'DELETE' => Http::response(null, 204),
                default => Http::response(['id' => $id, 'join_url' => "https://zoom.us/j/{$id}", 'start_url' => "https://zoom.us/s/{$id}?zak=secret", 'password' => 'pass'.$id]),
            };
        },
    ]);
}

/**
 * A Workspace service account with a freshly generated key.
 */
function configureGoogleMeet(): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privateKey);
    config([
        'services.google_meet.credentials' => json_encode(['client_email' => 'meetings@acme.iam.gserviceaccount.com', 'private_key' => $privateKey]),
        'services.google_meet.calendar_user' => 'calendar@acme.test',
        'services.google_meet.as_organizer' => true,
    ]);
}

function conferencePayload(array $overrides = []): array
{
    return [
        'title' => 'Release review',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'Asia/Dhaka',
        'participants' => [['employee_id' => test()->guest->id, 'is_required' => true]],
        'conference_provider' => 'zoom',
        ...$overrides,
    ];
}

/*
 * Zoom
 */

test('a meeting with Zoom gets its own Zoom call and link', function () {
    fakeZoom();

    $response = $this->postJson(route('meeting.store'), conferencePayload(['online_url' => 'https://example.test/ignored']))->assertCreated();

    $response->assertJsonPath('data.online_url', 'https://zoom.us/j/901')
        ->assertJsonPath('data.conference.provider', 'zoom')
        ->assertJsonPath('data.conference.status', 'ready')
        ->assertJsonPath('data.conference.passcode', 'pass901')
        ->assertJsonPath('data.conference.host_url', 'https://zoom.us/s/901?zak=secret');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/users/organizer%40acme.test/meetings')
        && $request['topic'] === 'Release review'
        && $request['start_time'] === '2026-10-22T04:00:00Z'
        && $request['duration'] === 60
        && $request['timezone'] === 'Asia/Dhaka');

    $meeting = Meeting::find($response->json('data.id'));
    expect($meeting->getRawOriginal('conference_host_url'))->not->toContain('zoom.us');
});

test('only the people who run the meeting see the Zoom host link', function () {
    fakeZoom();
    $meetingId = $this->postJson(route('meeting.store'), conferencePayload())->json('data.id');
    $guestUser = createUser(['employee_id' => $this->guest->id]);
    $guestUser->role->permissions()->sync(Permission::where('slug', 'meeting.access')->pluck('id'));
    cache()->forget("role:{$guestUser->role_id}:permissions");
    Passport::actingAs($guestUser);

    $this->getJson(route('meeting.show', $meetingId))
        ->assertOk()
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/901')
        ->assertJsonPath('data.conference.host_url', null);
});

test('when the organizer is not a Zoom user the shared host runs the call', function () {
    fakeZoom(['api.zoom.us/v2/users/organizer%40acme.test/meetings' => Http::response(['code' => 1001, 'message' => 'User does not exist.'], 404)]);

    $this->postJson(route('meeting.store'), conferencePayload())->assertCreated()->assertJsonPath('data.conference.status', 'ready');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/users/host%40acme.test/meetings'));
});

test('rescheduling updates the Zoom call and cancelling removes it', function () {
    fakeZoom();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), conferencePayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), [
        'starts_at' => '2026-10-23 15:00',
        'ends_at' => '2026-10-23 15:30',
        'lock_version' => $meeting->lock_version,
    ])->assertOk()->assertJsonPath('data.online_url', 'https://zoom.us/j/901');

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_ends_with($request->url(), '/meetings/901')
        && $request['start_time'] === '2026-10-23T09:00:00Z'
        && $request['duration'] === 30);

    $this->postJson(route('meeting.cancel', $meeting->id), ['reason' => 'Release slipped'])->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/meetings/901'));
    expect($meeting->fresh())->online_url->toBeNull()->conference_external_id->toBeNull();
});

test('a link made by Zoom cannot be overwritten by hand', function () {
    fakeZoom();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), conferencePayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), ['online_url' => 'https://example.test/other', 'lock_version' => $meeting->lock_version])
        ->assertOk()
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/901');
});

test('switching to a pasted link removes the Zoom call and keeps the new link', function () {
    fakeZoom();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), conferencePayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), [
        'conference_provider' => null,
        'online_url' => 'https://teams.example.test/room',
        'lock_version' => $meeting->lock_version,
    ])->assertOk()->assertJsonPath('data.online_url', 'https://teams.example.test/room');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/meetings/901'));
    expect($meeting->fresh()->conference_external_provider)->toBeNull();
});

test('each occurrence of a series gets its own Zoom call', function () {
    fakeZoom();

    $response = $this->postJson(route('meeting.store'), conferencePayload([
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ]))->assertCreated();

    $links = Meeting::where('series_id', $response->json('data.series_id'))->orderBy('starts_at')->pluck('online_url')->all();
    expect($links)->toBe(['https://zoom.us/j/901', 'https://zoom.us/j/902', 'https://zoom.us/j/903'])
        ->and(MeetingSeries::find($response->json('data.series_id'))->template['conference_provider'])->toBe('zoom');
});

test('a Zoom failure keeps the meeting and can be retried', function () {
    fakeZoom(['api.zoom.us/v2/users/*/meetings' => Http::sequence()
        ->push(['code' => 124, 'message' => 'Invalid access token.'], 401)
        ->push(['id' => 777, 'join_url' => 'https://zoom.us/j/777', 'start_url' => 'https://zoom.us/s/777', 'password' => 'x'], 201)]);

    $response = $this->postJson(route('meeting.store'), conferencePayload())->assertCreated();
    $response->assertJsonPath('data.conference.status', 'failed')
        ->assertJsonPath('data.online_url', null);
    expect($response->json('data.conference.error'))->toContain('Invalid access token');

    $this->postJson(route('meeting.conference.sync', $response->json('data.id')))
        ->assertOk()
        ->assertJsonPath('data.conference.status', 'ready')
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/777');
});

test('a provider without credentials cannot be chosen', function () {
    config(['services.zoom.client_secret' => null]);

    $this->postJson(route('meeting.store'), conferencePayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('conference_provider');

    $this->getJson(route('meeting.conference-providers'))
        ->assertOk()
        ->assertJsonPath('data', [
            ['value' => 'zoom', 'title' => 'Zoom', 'configured' => false],
            ['value' => 'google_meet', 'title' => 'Google Meet', 'configured' => false],
        ]);
});

/*
 * Google Meet
 */

test('a meeting with Google Meet becomes a calendar event with guests and a Meet link', function () {
    configureGoogleMeet();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
        GOOGLE_EVENTS.'*' => Http::response(['id' => 'evt123', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij', 'htmlLink' => 'https://calendar.google.com/event?eid=evt123']),
    ]);

    $response = $this->postJson(route('meeting.store'), conferencePayload(['conference_provider' => 'google_meet']))->assertCreated();

    $response->assertJsonPath('data.online_url', 'https://meet.google.com/abc-defg-hij')
        ->assertJsonPath('data.conference.label', 'Google Meet')
        ->assertJsonPath('data.conference.host_url', 'https://calendar.google.com/event?eid=evt123');
    expect(Meeting::find($response->json('data.id'))->conference_external_id)->toBe('organizer@acme.test#evt123');

    Http::assertSent(function (Request $request) {
        if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
            return false;
        }
        [, $claims] = explode('.', $request['assertion']);
        $claims = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

        return $claims['sub'] === 'organizer@acme.test' && $claims['scope'] === 'https://www.googleapis.com/auth/calendar.events';
    });
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_contains($request->url(), 'conferenceDataVersion=1')
        && $request['attendees'] === [['email' => 'guest@acme.test']]
        && $request['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet'
        && $request['start']['timeZone'] === 'Asia/Dhaka');
});

test('adding a participant updates the Google Meet guests', function () {
    configureGoogleMeet();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
        GOOGLE_EVENTS.'*' => Http::response(['id' => 'evt123', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']),
    ]);
    $meeting = Meeting::find($this->postJson(route('meeting.store'), conferencePayload(['conference_provider' => 'google_meet']))->json('data.id'));
    $newcomer = Employee::factory()->create(['company_id' => $this->company->id, 'email' => 'new@acme.test']);

    $this->patchJson(route('meeting.update', $meeting->id), [
        'participants' => [['employee_id' => $this->guest->id, 'is_required' => true], ['employee_id' => $newcomer->id, 'is_required' => false]],
        'lock_version' => $meeting->lock_version,
    ])->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_contains($request->url(), '/events/evt123')
        && collect($request['attendees'])->pluck('email')->sort()->values()->all() === ['guest@acme.test', 'new@acme.test']);
});

test('when Workspace will not act as the organizer the shared calendar is used', function () {
    configureGoogleMeet();
    Http::fake([
        'oauth2.googleapis.com/token' => function (Request $request) {
            [, $claims] = explode('.', $request['assertion']);
            $sub = json_decode(base64_decode(strtr($claims, '-_', '+/')), true)['sub'];

            return $sub === 'organizer@acme.test'
                ? Http::response(['error' => 'unauthorized_client', 'error_description' => 'Client is unauthorized to retrieve access tokens.'], 401)
                : Http::response(['access_token' => 'shared-token', 'expires_in' => 3600]);
        },
        GOOGLE_EVENTS.'*' => Http::response(['id' => 'evt9', 'hangoutLink' => 'https://meet.google.com/xyz']),
    ]);

    $id = $this->postJson(route('meeting.store'), conferencePayload(['conference_provider' => 'google_meet']))->assertCreated()->json('data.id');

    expect(Meeting::find($id)->conference_external_id)->toBe('calendar@acme.test#evt9');
});

test('occurrences a changed series rule drops lose their Zoom calls', function () {
    fakeZoom();
    $seriesId = $this->postJson(route('meeting.store'), conferencePayload([
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ]))->json('data.series_id');
    $first = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->first();

    $this->patchJson(route('meeting.update', $first->id), [
        'scope' => 'all',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 2],
        'lock_version' => $first->lock_version,
    ])->assertOk();

    expect(Meeting::where('series_id', $seriesId)->count())->toBe(2);
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/meetings/903'));
});

test('the meeting form starts with the signed-in person and the providers that are set up', function () {
    $this->getJson(route('meeting.form-context'))
        ->assertOk()
        ->assertJsonPath('data.me.id', $this->employee->id)
        ->assertJsonPath('data.me.name', $this->employee->name)
        ->assertJsonPath('data.conference_providers.0', ['value' => 'zoom', 'title' => 'Zoom', 'configured' => true]);
});

test('the organizer can also host the meeting', function () {
    fakeZoom();

    $this->postJson(route('meeting.store'), conferencePayload(['chair_id' => $this->employee->id]))
        ->assertCreated()
        ->assertJsonPath('data.chair.id', $this->employee->id)
        ->assertJsonCount(2, 'data.participants');
});
