<?php

use App\Notifications\Authentication\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

uses(RefreshDatabase::class);

test('can request a password reset link with a valid email', function () {
    Notification::fake();

    $user = createUser();

    $response = $this->postJson('/api/v1/forgot-password', [
        'email' => $user->email,
    ]);

    $response->assertOk()
        ->assertJson(fn ($json) => $json->has('status')->has('message')->has('data'));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('cannot request a password reset link for an unknown email', function () {
    Notification::fake();

    $response = $this->postJson('/api/v1/forgot-password', [
        'email' => 'unknown@example.com',
    ]);

    $response->assertStatus(404);

    Notification::assertNothingSent();
});

test('cannot request a password reset link for an inactive user', function () {
    Notification::fake();

    $user = createUser(['is_active' => false]);

    $response = $this->postJson('/api/v1/forgot-password', [
        'email' => $user->email,
    ]);

    $response->assertStatus(404);

    Notification::assertNothingSent();
});

test('forgot password requires a valid email', function () {
    $response = $this->postJson('/api/v1/forgot-password', [
        'email' => 'not-an-email',
    ]);

    $response->assertStatus(422);
});

test('can reset password with a valid token', function () {
    $user = createUser();

    $token = Password::createToken($user);

    $response = $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertOk()
        ->assertJson(fn ($json) => $json->has('status')->has('message')->has('data'));

    $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
});

test('cannot reset password with an invalid token', function () {
    $user = createUser();

    $response = $this->postJson('/api/v1/reset-password', [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(404);

    $this->assertFalse(Hash::check('new-password', $user->fresh()->password));
});

test('reset password requires matching password confirmation', function () {
    $user = createUser();

    $token = Password::createToken($user);

    $response = $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'different-password',
    ]);

    $response->assertStatus(422);
});

test('resetting password revokes all existing sessions', function () {
    Client::factory()->asPersonalAccessTokenClient()->create();
    $user = createUser();
    $accessToken = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
        'remember' => false,
    ])->json('data.token');
    $tokenId = json_decode(base64_decode(explode('.', $accessToken)[1]), true)['jti'];

    $this->postJson('/api/v1/reset-password', [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    expect(Token::find($tokenId)->revoked)->toBeTrue();
    $this->assertDatabaseMissing('login_logs', ['user_id' => $user->id, 'logged_out_at' => null]);
});
