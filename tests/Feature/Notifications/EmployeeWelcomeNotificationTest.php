<?php

use App\Models\User;
use App\Notifications\Authentication\ResetPasswordNotification;
use App\Notifications\Employee\EmployeeWelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('employee welcome notification has a custom greeting, subject, and set-password link', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);

    $mail = (new EmployeeWelcomeNotification('test-token'))->toMail($user);

    expect($mail->subject)->toBe('Welcome to the Team!')
        ->and($mail->greeting)->toBe('Hi Ada Lovelace,')
        ->and($mail->actionUrl)->toContain('test-token')
        ->and($mail->actionUrl)->toContain(urlencode($user->email));
});

test('storing a user via the password broker callback sends the welcome notification, not the default reset notification', function () {
    Notification::fake();

    $user = User::factory()->create();

    Password::sendResetLink(
        ['email' => $user->email],
        fn (User $user, string $token) => $user->notify(new EmployeeWelcomeNotification($token))
    );

    Notification::assertSentTo($user, EmployeeWelcomeNotification::class);
    Notification::assertNotSentTo($user, ResetPasswordNotification::class);
});
