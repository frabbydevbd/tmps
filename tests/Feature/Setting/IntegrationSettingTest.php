<?php

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Setting\IntegrationSetting;
use App\Services\Setting\IntegrationSettingService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);

    config([
        'services.zoom.account_id' => null,
        'services.zoom.client_id' => 'env-client-id',
        'services.zoom.client_secret' => null,
    ]);
});

/**
 * A Google service account key with a real private key.
 *
 * @return array{json: string, client_email: string}
 */
function googleServiceAccountKey(): array
{
    $privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($privateKey, $pem);
    $clientEmail = 'calendar-bot@demo-project.iam.gserviceaccount.com';

    return [
        'json' => json_encode(['type' => 'service_account', 'client_email' => $clientEmail, 'private_key' => $pem]),
        'client_email' => $clientEmail,
    ];
}

function integrationGroup(array $groups, string $key): array
{
    return collect($groups)->firstWhere('key', $key);
}

function integrationField(array $group, string $key): array
{
    return collect($group['fields'])->firstWhere('key', $key);
}

test('lists every integration from the registry with field sources', function () {
    $response = $this->getJson(route('integration.index'))->assertOk();

    expect(collect($response->json('data'))->pluck('key')->all())
        ->toBe(array_keys(config('integrations')));

    $zoom = integrationGroup($response->json('data'), 'zoom');
    expect(integrationField($zoom, 'client_id'))
        ->toMatchArray(['source' => 'env', 'value' => 'env-client-id', 'secret' => false])
        ->and(integrationField($zoom, 'account_id')['source'])->toBe('none')
        ->and($zoom['status'])->toBe('incomplete')
        ->and($zoom['missing'])->toBe(['Account ID', 'Client secret']);
});

test('saving applies the values right away and stores them encrypted', function () {
    $response = $this->putJson(route('integration.update', 'zoom'), [
        'values' => [
            'account_id' => 'acc-123',
            'client_id' => 'saved-client-id',
            'client_secret' => 'super-secret-value',
            'host_as_organizer' => false,
        ],
    ])->assertOk();

    expect(config('services.zoom.client_id'))->toBe('saved-client-id')
        ->and(config('services.zoom.client_secret'))->toBe('super-secret-value')
        ->and(config('services.zoom.host_as_organizer'))->toBeFalse()
        ->and($response->json('data.status'))->toBe('configured');

    $rawSecret = DB::table('integration_settings')->where('key', 'zoom.client_secret')->value('value');
    expect($rawSecret)->not->toContain('super-secret-value')
        ->and(Crypt::decryptString($rawSecret))->toBe('super-secret-value');
});

test('secret values are never sent back to the browser', function () {
    $this->putJson(route('integration.update', 'zoom'), [
        'values' => ['client_secret' => 'super-secret-value'],
    ])->assertOk()->assertDontSee('super-secret-value');

    $response = $this->getJson(route('integration.index'))
        ->assertOk()
        ->assertDontSee('super-secret-value');

    expect(integrationField(integrationGroup($response->json('data'), 'zoom'), 'client_secret'))
        ->toMatchArray(['source' => 'settings', 'value' => null, 'is_set' => true, 'hint' => '•••• alue']);
});

test('an empty secret keeps the saved one and clearing it goes back to env', function () {
    config(['services.zoom.client_secret' => 'env-secret']);
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_secret' => 'saved-secret']])->assertOk();

    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_secret' => '']])->assertOk();
    expect(config('services.zoom.client_secret'))->toBe('saved-secret');

    $this->putJson(route('integration.update', 'zoom'), ['clear' => ['client_secret']])->assertOk();
    expect(config('services.zoom.client_secret'))->toBe('env-secret');
    $this->assertDatabaseMissing('integration_settings', ['key' => 'zoom.client_secret']);
});

test('an empty regular field goes back to its env value', function () {
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_id' => 'saved-client-id']])->assertOk();
    expect(config('services.zoom.client_id'))->toBe('saved-client-id');

    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_id' => '']])->assertOk();
    expect(config('services.zoom.client_id'))->toBe('env-client-id');
});

test('fields outside the registry and unknown integrations are rejected', function () {
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['base_url' => 'https://evil.test']])
        ->assertUnprocessable();

    $this->putJson('/api/v1/setting/integrations/database', ['values' => ['password' => 'x']])
        ->assertNotFound();

    expect(IntegrationSetting::count())->toBe(0);
});

test('fields are validated by their type', function () {
    $this->putJson(route('integration.update', 'mail'), [
        'values' => ['port' => 'abc', 'from_address' => 'not-an-email', 'mailer' => 'sendgrid'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['values.port', 'values.from_address', 'values.mailer']);
});

test('a google service account key must contain a usable private key', function () {
    $this->putJson(route('integration.update', 'google_meet'), [
        'values' => ['credentials' => json_encode(['client_email' => 'a@b.test', 'private_key' => 'broken'])],
    ])->assertUnprocessable()->assertJsonValidationErrors('values.credentials');

    $key = googleServiceAccountKey();
    $response = $this->putJson(route('integration.update', 'google_meet'), [
        'values' => ['credentials' => $key['json']],
    ])->assertOk();

    expect(integrationField($response->json('data'), 'credentials')['hint'])->toBe($key['client_email'])
        ->and(config('services.google_meet.credentials'))->toBe($key['json']);
});

test('a new process applies the saved values over its own env values', function () {
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_id' => 'saved-client-id']])->assertOk();

    config(['services.zoom.client_id' => 'value-from-another-env']);
    (new IntegrationSettingService)->apply();

    expect(config('services.zoom.client_id'))->toBe('saved-client-id');
});

test('queued jobs pick up settings saved by another process', function () {
    app(IntegrationSettingService::class)->apply();
    IntegrationSetting::create(['key' => 'zoom.client_id', 'value' => 'saved-elsewhere']);
    cache()->forget(IntegrationSettingService::CACHE_KEY);

    dispatch(function () {
        cache()->put('zoom-client-id-in-job', config('services.zoom.client_id'));
    });

    expect(cache()->get('zoom-client-id-in-job'))->toBe('saved-elsewhere');
});

test('saving mail settings rebuilds an already resolved mailer', function () {
    config(['mail.mailers.smtp.host' => 'old-smtp.test']);
    expect(app('mail.manager')->mailer('smtp')->getSymfonyTransport()->getStream()->getHost())->toBe('old-smtp.test');

    $this->putJson(route('integration.update', 'mail'), ['values' => ['host' => 'new-smtp.test']])->assertOk();

    expect(app('mail.manager')->mailer('smtp')->getSymfonyTransport()->getStream()->getHost())->toBe('new-smtp.test');
});

test('users need the integration permissions', function () {
    $role = Role::factory()->create();
    $role->permissions()->sync(Permission::where('slug', 'integration.access')->pluck('id'));
    Passport::actingAs(createUser(['role_id' => $role->id]));

    $this->getJson(route('integration.index'))->assertOk();
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_id' => 'x']])->assertForbidden();
    $this->postJson(route('integration.test', 'zoom'))->assertForbidden();

    Passport::actingAs(createUser());
    $this->getJson(route('integration.index'))->assertForbidden();
});

test('testing zoom asks for a token with the saved credentials', function () {
    Http::fake(['zoom.us/oauth/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600])]);
    $this->putJson(route('integration.update', 'zoom'), [
        'values' => ['account_id' => 'acc-123', 'client_secret' => 'secret'],
    ])->assertOk();

    $this->postJson(route('integration.test', 'zoom'))
        ->assertOk()
        ->assertJsonPath('message', 'Connected to Zoom.');

    Http::assertSent(fn ($request) => $request['account_id'] === 'acc-123'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('env-client-id:secret')));
});

test('a failed zoom test explains why', function () {
    Http::fake(['zoom.us/oauth/token' => Http::response(['reason' => 'Invalid client_id or client_secret'], 400)]);
    $this->putJson(route('integration.update', 'zoom'), [
        'values' => ['account_id' => 'acc-123', 'client_secret' => 'wrong'],
    ])->assertOk();

    $this->postJson(route('integration.test', 'zoom'))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Zoom refused the credentials (HTTP 400): Invalid client_id or client_secret.');
});

test('testing without credentials lists what is missing', function () {
    $this->postJson(route('integration.test', 'zoom'))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Save the Zoom settings first: Account ID, Client secret are missing.');
});

test('testing slack posts a message to the webhook', function () {
    Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
    $this->putJson(route('integration.update', 'slack'), [
        'values' => ['webhook_url' => 'https://hooks.slack.com/services/T000/B000/XXXX'],
    ])->assertOk();

    $this->postJson(route('integration.test', 'slack'))->assertOk();

    Http::assertSent(fn ($request) => $request->url() === 'https://hooks.slack.com/services/T000/B000/XXXX'
        && str_contains($request['text'], 'Test message'));
});

test('testing mail sends a test email to the given address', function () {
    $this->putJson(route('integration.update', 'mail'), [
        'values' => ['host' => 'smtp.test', 'from_address' => 'no-reply@company.test'],
    ])->assertOk();
    config(['mail.default' => 'array']);

    $this->postJson(route('integration.test', 'mail'), ['email' => 'admin@company.test'])
        ->assertOk()
        ->assertJsonPath('message', 'A test email was sent to admin@company.test.');

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe('admin@company.test');
});

test('testing google meet signs in as the calendar user', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600])]);
    $this->putJson(route('integration.update', 'google_meet'), [
        'values' => ['credentials' => googleServiceAccountKey()['json'], 'calendar_user' => 'calendar@company.test'],
    ])->assertOk();

    $this->postJson(route('integration.test', 'google_meet'))
        ->assertOk()
        ->assertJsonPath('message', 'Connected to Google Calendar as calendar@company.test.');
});

test('sso has no connection test', function () {
    $this->postJson(route('integration.test', 'sso'))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This integration has no connection test.');
});

test('each integration only reports its own saved values', function () {
    $this->putJson(route('integration.update', 'zoom'), ['values' => ['client_id' => 'saved-client-id']])->assertOk();

    $groups = $this->getJson(route('integration.index'))->assertOk()->json('data');

    expect(integrationGroup($groups, 'zoom'))->toMatchArray(['saved_fields' => 1, 'updated_by' => ['id' => $this->user->id, 'name' => $this->user->name]])
        ->and(integrationGroup($groups, 'mail'))->toMatchArray(['saved_fields' => 0, 'updated_at' => null, 'updated_by' => null]);
});

test('mail delivered to the log only is reported as off', function () {
    $response = $this->putJson(route('integration.update', 'mail'), [
        'values' => ['mailer' => 'log', 'host' => 'smtp.test', 'port' => 587, 'from_address' => 'no-reply@company.test'],
    ])->assertOk();

    expect($response->json('data.status'))->toBe('off')
        ->and($response->json('data.notice'))->toContain('no email leaves the server');

    $response = $this->putJson(route('integration.update', 'mail'), ['values' => ['mailer' => 'smtp']])->assertOk();
    expect($response->json('data'))->toMatchArray(['status' => 'configured', 'notice' => null]);
});

test('fields say whether env has a value to fall back to', function () {
    $zoom = integrationGroup($this->getJson(route('integration.index'))->json('data'), 'zoom');

    expect(integrationField($zoom, 'client_id')['env_set'])->toBeTrue()
        ->and(integrationField($zoom, 'account_id')['env_set'])->toBeFalse();
});
