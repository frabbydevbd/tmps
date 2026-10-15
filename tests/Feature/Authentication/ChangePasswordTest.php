<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

uses(RefreshDatabase::class);

beforeEach(function () {
    Client::factory()->asPersonalAccessTokenClient()->create();
});

function loginForChangePasswordTest(User $user, string $password = 'password'): string
{
    $response = test()->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => $password,
        'remember' => false,
    ]);

    return $response->json('data.token');
}

test('can change password with the correct current password', function () {
    $user = createUser();
    $token = loginForChangePasswordTest($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/change-password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertOk();
    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

test('cannot change password with an incorrect current password', function () {
    $user = createUser();
    $token = loginForChangePasswordTest($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/change-password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(422);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('new password must be confirmed', function () {
    $user = createUser();
    $token = loginForChangePasswordTest($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/change-password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'different-password',
    ]);

    $response->assertStatus(422);
});

test('new password must differ from the current password', function () {
    $user = createUser();
    $token = loginForChangePasswordTest($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/change-password', [
        'current_password' => 'password',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertStatus(422);
});

test('new password must meet the minimum length', function () {
    $user = createUser();
    $token = loginForChangePasswordTest($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/change-password', [
        'current_password' => 'password',
        'password' => 'short',
        'password_confirmation' => 'short',
    ]);

    $response->assertStatus(422);
});

test('changing password revokes other devices', function () {
    $user = createUser();
    $tokenA = loginForChangePasswordTest($user);
    $tokenB = loginForChangePasswordTest($user);

    $response = $this->withToken($tokenA)->postJson('/api/v1/account/change-password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertOk();

    $decodedTokenB = json_decode(base64_decode(explode('.', $tokenB)[1]), true);
    $tokenBId = $decodedTokenB['jti'];

    expect(Token::find($tokenBId)->revoked)->toBeTrue();
});
