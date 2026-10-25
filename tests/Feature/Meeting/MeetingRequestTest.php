<?php

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use App\Models\User;
use App\Notifications\Meeting\MeetingNotification;
use App\Notifications\Meeting\MeetingRequestNotification;
use App\Services\Meeting\MeetingRequestService;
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
    $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Rahim', 'last_name' => 'Uddin']);
    $this->user = createUser(['employee_id' => $this->employee->id]);
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    [$this->karim, $this->karimUser] = requestGuest('Karim');
    [$this->nusrat, $this->nusratUser] = requestGuest('Nusrat');
    [$this->farhana, $this->farhanaUser] = requestGuest('Farhana');

    config([
        'services.zoom.account_id' => 'acct', 'services.zoom.client_id' => 'client', 'services.zoom.client_secret' => 'secret',
        'services.zoom.host_email' => 'host@acme.test', 'services.zoom.host_as_organizer' => false,
    ]);
    Http::fake([
        'zoom.us/oauth/token' => Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600]),
        'api.zoom.us/v2/users/*/meetings' => Http::response(['id' => 501, 'join_url' => 'https://zoom.us/j/501', 'start_url' => 'https://zoom.us/s/501', 'password' => 'p'], 201),
    ]);
});

/**
 * @return array{0: Employee, 1: User}
 */
function requestGuest(string $name): array
{
    $employee = Employee::factory()->create(['company_id' => test()->company->id, 'first_name' => $name, 'last_name' => 'Demo']);
    $user = createUser(['employee_id' => $employee->id]);
    $user->role->permissions()->sync(Permission::whereIn('slug', ['meeting.access'])->pluck('id'));
    cache()->forget("role:{$user->role_id}:permissions");

    return [$employee, $user];
}

function requestMeeting(array $guests, array $extra = []): int
{
    return test()->postJson(route('meeting.store'), [
        'title' => 'Planning chat',
        'starts_at' => '2026-10-22 10:00',
        'ends_at' => '2026-10-22 10:30',
        'timezone' => 'UTC',
        'conference_provider' => 'zoom',
        'request' => true,
        'participants' => array_map(fn (Employee $guest) => ['employee_id' => $guest->id], $guests),
        ...$extra,
    ])->assertCreated()->json('data.id');
}

function answer(User $user, int $meetingId, string $response, ?string $note = null)
{
    Passport::actingAs($user);

    return test()->postJson(route('meeting.rsvp', $meetingId), ['response' => $response, 'note' => $note]);
}

test('a one-to-one request makes no call until the other person accepts, then confirms itself', function () {
    $id = requestMeeting([$this->karim]);

    $meeting = Meeting::find($id);
    expect($meeting->status)->toBe('requested')
        ->and($meeting->confirmation)->toBe('auto')
        ->and($meeting->online_url)->toBeNull();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.zoom.us'));
    Notification::assertSentTo($this->karimUser, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'meeting_request');
    Notification::assertSentTo($this->karimUser, MeetingNotification::class, fn ($notice) => $notice->kind === 'requested');

    answer($this->karimUser, $id, 'accepted')->assertOk()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.request.confirmed_by', $this->karimUser->name)
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/501');
    Notification::assertSentTo($this->user, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'meeting_confirmed' && $notice->details['auto']);
});

test('declining a one-to-one request closes it with the reason', function () {
    $id = requestMeeting([$this->karim]);

    answer($this->karimUser, $id, 'declined', 'On leave that day')->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'Karim Demo declined: On leave that day');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.zoom.us'));
    Notification::assertSentTo($this->user, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'request_closed');
});

test('with several people the organizer sees the answers and decides', function () {
    $id = requestMeeting([$this->karim, $this->nusrat, $this->farhana]);
    expect(Meeting::find($id)->confirmation)->toBe('organizer');

    answer($this->karimUser, $id, 'accepted')->assertOk()->assertJsonPath('data.status', 'requested');
    answer($this->nusratUser, $id, 'declined', 'Clashes with a client call');
    Notification::assertSentTo($this->user, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'request_answered');
    Notification::assertNotSentTo($this->user, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'request_all_answered');

    answer($this->farhanaUser, $id, 'tentative');
    Notification::assertSentTo($this->user, MeetingRequestNotification::class, fn ($notice) => $notice->kind === 'request_all_answered' && $notice->details['counts'] === ['accepted' => 1, 'tentative' => 1, 'declined' => 1, 'waiting' => 0]);

    Passport::actingAs($this->user);
    $this->getJson(route('meeting.show', $id))
        ->assertJsonPath('data.request.counts.accepted', 1)
        ->assertJsonPath('data.request.all_answered', true)
        ->assertJsonPath('data.request.declined.0.note', 'Clashes with a client call')
        ->assertJsonPath('data.abilities.confirm', true);

    // Only people who run the meeting confirm.
    Passport::actingAs($this->karimUser);
    $this->postJson(route('meeting.confirm', $id))->assertForbidden();

    Passport::actingAs($this->user);
    $this->postJson(route('meeting.confirm', $id), ['drop_declined' => true])->assertOk()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.online_url', 'https://zoom.us/j/501');
    expect(Meeting::find($id)->participants()->pluck('employee_id')->all())->not->toContain($this->nusrat->id);
    Notification::assertSentTo($this->karimUser, MeetingNotification::class, fn ($notice) => $notice->kind === 'confirmed');
    $this->postJson(route('meeting.confirm', $id))->assertUnprocessable();
});

test('a recurring request is answered and confirmed once for the whole series', function () {
    $id = requestMeeting([$this->karim], ['recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 3]]);
    $seriesId = Meeting::find($id)->series_id;
    expect(Meeting::where('series_id', $seriesId)->pluck('status')->unique()->all())->toBe(['requested']);

    answer($this->karimUser, $id, 'accepted')->assertOk();

    expect(Meeting::where('series_id', $seriesId)->pluck('status')->unique()->all())->toBe(['scheduled'])
        ->and(Meeting::where('series_id', $seriesId)->first()->series->is_request)->toBeFalse();
});

test('moving a request asks everyone again, and withdrawing closes it', function () {
    $id = requestMeeting([$this->karim, $this->nusrat]);
    answer($this->karimUser, $id, 'accepted');

    Passport::actingAs($this->user);
    $lock = $this->getJson(route('meeting.show', $id))->json('data.lock_version');
    $this->putJson(route('meeting.update', $id), ['starts_at' => '2026-10-23 10:00', 'ends_at' => '2026-10-23 10:30', 'lock_version' => $lock])->assertOk()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.request.counts.waiting', 2);

    $this->postJson(route('meeting.cancel', $id), ['reason' => 'Plans changed'])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'Plans changed');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.zoom.us'));
});

test('requests hold the time for conflicts, show in the requests list and expire unconfirmed', function () {
    $id = requestMeeting([$this->karim, $this->nusrat]);

    $this->postJson(route('meeting.conflicts'), ['starts_at' => '2026-10-22 10:15', 'ends_at' => '2026-10-22 10:45', 'timezone' => 'UTC', 'participants' => [['employee_id' => $this->karim->id]]])
        ->assertJsonPath('data.0.is_request', true);

    $this->getJson(route('meeting.requests'))->assertOk()->assertJsonPath('data.my_requests.0.id', $id)->assertJsonPath('data.my_requests.0.request.counts.waiting', 2);
    Passport::actingAs($this->karimUser);
    $this->getJson(route('meeting.requests'))->assertJsonPath('data.waiting_for_me.0.my_rsvp', 'invited');

    $service = app(MeetingRequestService::class);
    $this->travelTo('2026-10-21 11:00:00');
    expect($service->processDue())->toBe(['closed' => 0, 'reminded' => 1])
        ->and($service->processDue())->toBe(['closed' => 0, 'reminded' => 0]);

    $this->travelTo('2026-10-22 10:01:00');
    expect($service->processDue()['closed'])->toBe(1)
        ->and(Meeting::find($id)->status)->toBe('cancelled');
});

test('without the request option a meeting is scheduled right away as before', function () {
    $id = requestMeeting([$this->karim], ['request' => false]);

    expect(Meeting::find($id)->status)->toBe('scheduled');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.zoom.us/v2/users'));
});
