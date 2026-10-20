<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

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
    $this->eventNumber = 0;

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privateKey);
    config([
        'services.google_meet.credentials' => json_encode(['client_email' => 'meetings@acme.iam.gserviceaccount.com', 'private_key' => $privateKey]),
        'services.google_meet.calendar_user' => 'calendar@acme.test',
        'services.google_meet.as_organizer' => true,
        'services.google_meet.sync_all_meetings' => true,
        'app.frontend_url' => 'https://tmps.test',
    ]);
});

/**
 * A fake Google Calendar: hands out tokens and numbered events, with a Meet
 * link when one is asked for.
 */
function fakeGoogleCalendar(array $overrides = []): void
{
    Http::fake($overrides + [
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
        'www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) {
            if ($request->method() === 'DELETE') {
                return Http::response(null, 204);
            }
            $id = $request->method() === 'POST'
                ? 'evt'.(++test()->eventNumber)
                : basename(parse_url($request->url(), PHP_URL_PATH));

            return Http::response([
                'id' => $id,
                'htmlLink' => "https://calendar.google.com/event?eid={$id}",
                ...(isset($request['conferenceData']) ? ['hangoutLink' => 'https://meet.google.com/abc-defg-hij'] : []),
            ]);
        },
    ]);
}

function calendarPayload(array $overrides = []): array
{
    return [
        'title' => 'Quarterly planning',
        'purpose' => 'Agree the Q1 plan.',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 11:00',
        'timezone' => 'Asia/Dhaka',
        'location' => 'Board room, 4th floor',
        'participants' => [['employee_id' => test()->guest->id, 'is_required' => true]],
        ...$overrides,
    ];
}

/**
 * Requests that touched calendar events, as "METHOD event-id".
 *
 * @return array<int, string>
 */
function calendarCalls(): array
{
    return Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request) => str_contains($request->url(), '/calendars/primary/events'))
        ->map(fn (Request $request) => $request->method().' '.(preg_match('#/events/([^?]+)#', $request->url(), $match) ? $match[1] : 'new'))
        ->values()
        ->all();
}

test('an in-person meeting goes in the organizer\'s and guests\' Google Calendars', function () {
    fakeGoogleCalendar();

    $response = $this->postJson(route('meeting.store'), calendarPayload())->assertCreated();

    $response->assertJsonPath('data.calendar.status', 'synced')
        ->assertJsonPath('data.calendar.url', 'https://calendar.google.com/event?eid=evt1')
        ->assertJsonPath('data.calendar.error', null);
    expect(Meeting::find($response->json('data.id'))->calendar_event_id)->toBe('organizer@acme.test#evt1');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_contains($request->url(), 'sendUpdates=all')
        && ! str_contains($request->url(), 'conferenceDataVersion')
        && ! isset($request['conferenceData'])
        && $request['summary'] === 'Quarterly planning'
        && $request['location'] === 'Board room, 4th floor'
        && $request['start'] === ['dateTime' => '2026-10-22T10:00:00+06:00', 'timeZone' => 'Asia/Dhaka']
        && $request['end'] === ['dateTime' => '2026-10-22T11:00:00+06:00', 'timeZone' => 'Asia/Dhaka']
        && $request['attendees'] === [['email' => 'guest@acme.test']]
        && $request['visibility'] === 'default'
        && str_contains($request['description'], 'Agree the Q1 plan.')
        && str_contains($request['description'], 'Meeting page: https://tmps.test/meeting/meeting/'.Meeting::first()->id));
});

test('a pasted online link is shown in the calendar event', function () {
    fakeGoogleCalendar();

    $this->postJson(route('meeting.store'), calendarPayload(['location' => null, 'online_url' => 'https://teams.example.test/room']))->assertCreated();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_contains($request->url(), '/events')
        && str_contains($request['description'], 'Join: https://teams.example.test/room'));
});

test('a Zoom meeting\'s calendar event gets the Zoom link once the call exists', function () {
    config([
        'services.zoom.account_id' => 'acct',
        'services.zoom.client_id' => 'client',
        'services.zoom.client_secret' => 'secret',
        'services.zoom.host_email' => 'host@acme.test',
        'services.zoom.host_as_organizer' => true,
    ]);
    fakeGoogleCalendar([
        'zoom.us/oauth/token' => Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600]),
        'api.zoom.us/v2/users/*/meetings' => Http::response(['id' => 901, 'join_url' => 'https://zoom.us/j/901', 'start_url' => 'https://zoom.us/s/901', 'password' => 'pass'], 201),
    ]);

    $this->postJson(route('meeting.store'), calendarPayload(['conference_provider' => 'zoom']))
        ->assertCreated()
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/901')
        ->assertJsonPath('data.calendar.status', 'synced');

    expect(calendarCalls())->toBe(['POST new', 'PATCH evt1']);
    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_contains($request['description'], 'Join: https://zoom.us/j/901'));
});

test('rescheduling updates the calendar event and cancelling removes it', function () {
    fakeGoogleCalendar();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), calendarPayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), [
        'starts_at' => '2026-10-23 15:00',
        'ends_at' => '2026-10-23 15:30',
        'lock_version' => $meeting->lock_version,
    ])->assertOk()->assertJsonPath('data.calendar.status', 'synced');

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_contains($request->url(), '/events/evt1?sendUpdates=all')
        && $request['start']['dateTime'] === '2026-10-23T15:00:00+06:00');

    $this->postJson(route('meeting.cancel', $meeting->id), ['reason' => 'Plan moved to next week'])->assertOk();

    expect(calendarCalls())->toBe(['POST new', 'PATCH evt1', 'DELETE evt1'])
        ->and($meeting->fresh())->calendar_event_id->toBeNull()->calendar_status->toBeNull();
});

test('changes the event does not show leave Google alone', function () {
    fakeGoogleCalendar();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), calendarPayload())->json('data.id'));

    $meeting->update(['notes' => 'Bring the budget sheet.']);

    expect(calendarCalls())->toBe(['POST new']);
});

test('an event deleted in Google Calendar is created again on the next change', function () {
    fakeGoogleCalendar(['www.googleapis.com/calendar/v3/calendars/primary/events/evt1*' => Http::response(['error' => ['message' => 'Not Found']], 404)]);
    $meeting = Meeting::find($this->postJson(route('meeting.store'), calendarPayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), ['title' => 'Quarterly planning (moved)', 'lock_version' => $meeting->lock_version])->assertOk();

    expect(calendarCalls())->toBe(['POST new', 'PATCH evt1', 'POST new'])
        ->and($meeting->fresh()->calendar_event_id)->toBe('organizer@acme.test#evt2');
});

test('a Google Meet meeting is not put in the calendar twice', function () {
    fakeGoogleCalendar();

    $response = $this->postJson(route('meeting.store'), calendarPayload(['conference_provider' => 'google_meet']))->assertCreated();

    $response->assertJsonPath('data.online_url', 'https://meet.google.com/abc-defg-hij')
        ->assertJsonMissingPath('data.calendar');
    expect(calendarCalls())->toBe(['POST new'])
        ->and(Meeting::find($response->json('data.id'))->conference_external_id)->toBe('organizer@acme.test#evt1');
});

test('switching to Google Meet replaces the plain event with the Meet event', function () {
    fakeGoogleCalendar();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), calendarPayload())->json('data.id'));

    $this->patchJson(route('meeting.update', $meeting->id), ['conference_provider' => 'google_meet', 'lock_version' => $meeting->lock_version])
        ->assertOk()
        ->assertJsonPath('data.online_url', 'https://meet.google.com/abc-defg-hij');

    expect(calendarCalls())->toContain('DELETE evt1')
        ->and(collect(calendarCalls())->filter(fn ($call) => $call === 'POST new'))->toHaveCount(2)
        ->and($meeting->fresh())->calendar_event_id->toBeNull()->conference_external_id->toBe('organizer@acme.test#evt2');
});

test('a confidential meeting is a private event', function () {
    fakeGoogleCalendar();

    $this->postJson(route('meeting.store'), calendarPayload(['visibility' => 'confidential']))->assertCreated();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_contains($request->url(), '/events')
        && $request['visibility'] === 'private');
});

test('each occurrence of a series gets its own event and dropped ones lose it', function () {
    fakeGoogleCalendar();
    $seriesId = $this->postJson(route('meeting.store'), calendarPayload([
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3],
    ]))->assertCreated()->json('data.series_id');

    expect(Meeting::where('series_id', $seriesId)->orderBy('starts_at')->pluck('calendar_event_id')->all())
        ->toBe(['organizer@acme.test#evt1', 'organizer@acme.test#evt2', 'organizer@acme.test#evt3']);

    $first = Meeting::where('series_id', $seriesId)->orderBy('starts_at')->first();
    $this->patchJson(route('meeting.update', $first->id), [
        'scope' => 'all',
        'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 2],
        'lock_version' => $first->lock_version,
    ])->assertOk();

    expect(Meeting::where('series_id', $seriesId)->count())->toBe(2)
        ->and(calendarCalls())->toContain('DELETE evt3');
});

test('a Google failure keeps the meeting and shows why', function () {
    fakeGoogleCalendar(['www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['error' => ['message' => 'Calendar usage limits exceeded.']], 403)]);

    $response = $this->postJson(route('meeting.store'), calendarPayload())->assertCreated();

    $response->assertJsonPath('data.calendar.status', 'failed');
    expect($response->json('data.calendar.error'))->toContain('Calendar usage limits exceeded')
        ->and(Meeting::count())->toBe(1);
});

test('without Google set up, or with calendar sync off, nothing is sent', function (array $settings) {
    config($settings);
    Http::fake();

    $this->postJson(route('meeting.store'), calendarPayload())
        ->assertCreated()
        ->assertJsonMissingPath('data.calendar');

    Http::assertNothingSent();
})->with([
    'no credentials' => [['services.google_meet.credentials' => null]],
    'sync turned off' => [['services.google_meet.sync_all_meetings' => false]],
]);

test('adding a participant invites them to the calendar event', function () {
    fakeGoogleCalendar();
    $meeting = Meeting::find($this->postJson(route('meeting.store'), calendarPayload())->json('data.id'));
    $newcomer = Employee::factory()->create(['company_id' => $this->company->id, 'email' => 'new@acme.test']);

    $this->patchJson(route('meeting.update', $meeting->id), [
        'participants' => [['employee_id' => $this->guest->id, 'is_required' => true], ['employee_id' => $newcomer->id, 'is_required' => false]],
        'lock_version' => $meeting->lock_version,
    ])->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_contains($request->url(), '/events/evt1')
        && collect($request['attendees'])->pluck('email')->sort()->values()->all() === ['guest@acme.test', 'new@acme.test']);
});

test('a failed calendar sync can be retried', function () {
    fakeGoogleCalendar(['www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::sequence()
        ->push(['error' => ['message' => 'Backend Error']], 503)
        ->push(['id' => 'evt7', 'htmlLink' => 'https://calendar.google.com/event?eid=evt7'])]);
    $id = $this->postJson(route('meeting.store'), calendarPayload())->assertJsonPath('data.calendar.status', 'failed')->json('data.id');

    $this->postJson(route('meeting.calendar.sync', $id))
        ->assertOk()
        ->assertJsonPath('message', 'Google Calendar updated.')
        ->assertJsonPath('data.calendar.status', 'synced')
        ->assertJsonPath('data.calendar.url', 'https://calendar.google.com/event?eid=evt7');
});

test('retrying needs Google to be set up', function () {
    Http::fake();
    config(['services.google_meet.credentials' => null]);
    $id = $this->postJson(route('meeting.store'), calendarPayload())->json('data.id');

    $this->postJson(route('meeting.calendar.sync', $id))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Google Calendar is not set up yet. Ask an administrator to add its credentials.');
});

test('the meeting form knows saved meetings go in Google Calendar', function () {
    $this->getJson(route('meeting.form-context'))->assertOk()->assertJsonPath('data.google_calendar', true);

    config(['services.google_meet.sync_all_meetings' => false]);
    $this->getJson(route('meeting.form-context'))->assertOk()->assertJsonPath('data.google_calendar', false);
});
