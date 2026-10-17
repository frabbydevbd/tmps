<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function () {
    Client::factory()->asPersonalAccessTokenClient()->create();
});

function attemptLogin(User $user, string $password = 'password'): TestResponse
{
    return test()->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => $password,
        'remember' => false,
    ]);
}

function enableTwoFactorFor(User $user, string $token): array
{
    $secretResponse = test()->withToken($token)->postJson('/api/v1/account/two-factor/generate-secret', [
        'password' => 'password',
    ]);

    $secret = $secretResponse->json('data.secret');
    $code = (new Google2FA)->getCurrentOtp($secret);

    $enableResponse = test()->withToken($token)->postJson('/api/v1/account/two-factor/enable', [
        'code' => $code,
    ]);

    return [
        'secret' => $secret,
        'recovery_codes' => $enableResponse->json('data.recovery_codes'),
    ];
}

test('login does not require two-factor code when not enabled', function () {
    $user = createUser();

    $response = attemptLogin($user);

    $response->assertOk();
    expect($response->json('data.two_factor_required'))->toBeNull();
    expect($response->json('data.token'))->not->toBeNull();
});

test('cannot generate a two-factor secret with the wrong password', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');

    $response = $this->withToken($token)->postJson('/api/v1/account/two-factor/generate-secret', [
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(422);
});

test('can generate a two-factor secret and enable it', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');

    $result = enableTwoFactorFor($user, $token);

    expect($result['recovery_codes'])->toHaveCount(8);
    $this->assertDatabaseMissing('users', ['id' => $user->id, 'two_factor_confirmed_at' => null]);
});

test('cannot enable two-factor with an invalid code', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');

    $this->withToken($token)->postJson('/api/v1/account/two-factor/generate-secret', [
        'password' => 'password',
    ]);

    $response = $this->withToken($token)->postJson('/api/v1/account/two-factor/enable', [
        'code' => '000000',
    ]);

    $response->assertStatus(422);
});

test('login requires a two-factor code once enabled', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    enableTwoFactorFor($user, $token);

    $response = attemptLogin($user);

    $response->assertOk();
    expect($response->json('data.two_factor_required'))->toBeTrue();
    expect($response->json('data.challenge_token'))->not->toBeNull();
    expect($response->json('data.token'))->toBeNull();
});

test('can complete login with a valid two-factor code', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    $setup = enableTwoFactorFor($user, $token);

    $loginResponse = attemptLogin($user);
    $challengeToken = $loginResponse->json('data.challenge_token');

    $code = (new Google2FA)->getCurrentOtp($setup['secret']);

    $response = $this->postJson('/api/v1/login/two-factor-challenge', [
        'challenge_token' => $challengeToken,
        'code' => $code,
    ]);

    $response->assertOk();
    expect($response->json('data.token'))->not->toBeNull();
});

test('cannot complete login with an invalid two-factor code', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    enableTwoFactorFor($user, $token);

    $challengeToken = attemptLogin($user)->json('data.challenge_token');

    $response = $this->postJson('/api/v1/login/two-factor-challenge', [
        'challenge_token' => $challengeToken,
        'code' => '000000',
    ]);

    $response->assertStatus(422);
});

test('cannot complete login with an invalid challenge token', function () {
    $response = $this->postJson('/api/v1/login/two-factor-challenge', [
        'challenge_token' => 'not-a-real-token',
        'code' => '123456',
    ]);

    $response->assertStatus(422);
});

test('can complete login with a recovery code and it is single use', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    $setup = enableTwoFactorFor($user, $token);
    $recoveryCode = $setup['recovery_codes'][0];

    $challengeToken = attemptLogin($user)->json('data.challenge_token');

    $response = $this->postJson('/api/v1/login/two-factor-challenge', [
        'challenge_token' => $challengeToken,
        'code' => $recoveryCode,
    ]);
    $response->assertOk();

    $secondChallengeToken = attemptLogin($user)->json('data.challenge_token');
    $secondResponse = $this->postJson('/api/v1/login/two-factor-challenge', [
        'challenge_token' => $secondChallengeToken,
        'code' => $recoveryCode,
    ]);

    $secondResponse->assertStatus(422);
});

test('can disable two-factor with correct password and code', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    $setup = enableTwoFactorFor($user, $token);

    $code = (new Google2FA)->getCurrentOtp($setup['secret']);

    $response = $this->withToken($token)->postJson('/api/v1/account/two-factor/disable', [
        'password' => 'password',
        'code' => $code,
    ]);

    $response->assertOk();

    $loginResponse = attemptLogin($user);
    expect($loginResponse->json('data.two_factor_required'))->toBeNull();
});

test('cannot disable two-factor with an incorrect code', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    enableTwoFactorFor($user, $token);

    $response = $this->withToken($token)->postJson('/api/v1/account/two-factor/disable', [
        'password' => 'password',
        'code' => '000000',
    ]);

    $response->assertStatus(422);
});

test('can regenerate recovery codes', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    $setup = enableTwoFactorFor($user, $token);

    $response = $this->withToken($token)->postJson('/api/v1/account/two-factor/recovery-codes', [
        'password' => 'password',
    ]);

    $response->assertOk();
    $newCodes = $response->json('data.recovery_codes');

    expect($newCodes)->toHaveCount(8);
    expect($newCodes)->not->toEqual($setup['recovery_codes']);
});

test('cannot generate a new secret while two-factor is enabled', function () {
    $user = createUser();
    $token = attemptLogin($user)->json('data.token');
    $setup = enableTwoFactorFor($user, $token);

    $this->withToken($token)->postJson('/api/v1/account/two-factor/generate-secret', [
        'password' => 'password',
    ])->assertStatus(400);

    $user->refresh();
    expect($user->hasTwoFactorEnabled())->toBeTrue();
    expect($user->two_factor_secret)->toBe($setup['secret']);
});
