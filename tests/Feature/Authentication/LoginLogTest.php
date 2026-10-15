<?php

use App\Models\Authentication\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

uses(RefreshDatabase::class);

beforeEach(function () {
    Client::factory()->asPersonalAccessTokenClient()->create();
});

function loginAndGetToken(User $user, string $password = 'password'): string
{
    $response = test()->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => $password,
        'remember' => false,
    ]);

    return $response->json('data.token');
}

test('login records a login log entry', function () {
    $user = createUser();

    $token = loginAndGetToken($user);

    expect($token)->not->toBeNull();
    $this->assertDatabaseHas('login_logs', [
        'user_id' => $user->id,
    ]);
});

test('cannot view login logs without the correct password', function () {
    $user = createUser();
    $token = loginAndGetToken($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/login-logs', [
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(422);
});

test('can view login logs with the correct password', function () {
    $user = createUser();
    $token = loginAndGetToken($user);

    $response = $this->withToken($token)->postJson('/api/v1/account/login-logs', [
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJson(fn ($json) => $json->has('status')->has('message')->has('data'));

    $data = $response->json('data');
    expect($data)->toHaveCount(1);
    expect($data[0]['is_current_device'])->toBeTrue();
    expect($data[0]['is_active'])->toBeTrue();
});

test('can logout another device', function () {
    $user = createUser();
    $tokenA = loginAndGetToken($user);
    loginAndGetToken($user);

    $listResponse = $this->withToken($tokenA)->postJson('/api/v1/account/login-logs', [
        'password' => 'password',
    ]);

    $otherDevice = collect($listResponse->json('data'))
        ->firstWhere('is_current_device', false);

    $response = $this->withToken($tokenA)->postJson("/api/v1/account/login-logs/{$otherDevice['id']}/logout");

    $response->assertOk();

    $log = LoginLog::find($otherDevice['id']);
    expect($log->logged_out_at)->not->toBeNull();
    expect(Token::find($log->access_token_id)->revoked)->toBeTrue();
});

test('cannot logout another users device', function () {
    $userA = createUser();
    $userB = createUser();

    $tokenA = loginAndGetToken($userA);
    loginAndGetToken($userB);

    $userBLog = LoginLog::where('user_id', $userB->id)->first();

    $response = $this->withToken($tokenA)->postJson("/api/v1/account/login-logs/{$userBLog->id}/logout");

    $response->assertStatus(403);
});

test('logging out marks the login log as logged out', function () {
    $user = createUser();
    $token = loginAndGetToken($user);

    $this->withToken($token)->postJson('/api/v1/logout')->assertOk();

    $log = LoginLog::where('user_id', $user->id)->first();
    expect($log->logged_out_at)->not->toBeNull();
});
