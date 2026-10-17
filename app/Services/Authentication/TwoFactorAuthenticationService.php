<?php

namespace App\Services\Authentication;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthenticationService
{
    public function __construct(protected Google2FA $google2fa) {}

    public function generateSecret(User $user, string $password): array
    {
        $this->verifyPassword($user, $password);

        if ($user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-factor authentication is already enabled. Disable it before generating a new secret.', 400);
        }

        $secret = $this->google2fa->generateSecretKey();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return [
            'secret' => $secret,
            'qr_code_url' => $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function enable(User $user, string $code): array
    {
        if (! $user->two_factor_secret) {
            throw new ApiException('Two-factor setup has not been started.', 400);
        }

        if (! $this->google2fa->verifyKey($user->two_factor_secret, $this->normalizeCode($code), 1)) {
            throw new ApiException('The provided two-factor code is invalid.', 422);
        }

        $recoveryCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $recoveryCodes;
    }

    public function disable(User $user, string $password, string $code): void
    {
        $this->verifyPassword($user, $password);

        if (! $this->verifyCode($user, $code)) {
            throw new ApiException('The provided two-factor code is invalid.', 422);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * @return array<int, string>
     */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        $this->verifyPassword($user, $password);

        if (! $user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-factor authentication is not enabled.', 400);
        }

        $recoveryCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();

        return $recoveryCodes;
    }

    public function verifyCode(User $user, string $code): bool
    {
        if (! $user->two_factor_secret) {
            return false;
        }

        $code = $this->normalizeCode($code);

        if ($this->google2fa->verifyKey($user->two_factor_secret, $code, 1)) {
            return true;
        }

        return $this->consumeRecoveryCode($user, $code);
    }

    private function verifyPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw new ApiException('The provided password is incorrect.', 422);
        }
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $recoveryCodes = $user->two_factor_recovery_codes ?? [];

        $matched = collect($recoveryCodes)->first(
            fn (string $recoveryCode) => hash_equals($recoveryCode, $code)
        );

        if (! $matched) {
            return false;
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_values(array_diff($recoveryCodes, [$matched])),
        ])->save();

        return true;
    }

    private function normalizeCode(string $code): string
    {
        return str_replace(' ', '', trim($code));
    }

    /**
     * @return array<int, string>
     */
    private function generateRecoveryCodes(): array
    {
        return collect(range(1, 8))
            ->map(fn () => Str::random(10).'-'.Str::random(10))
            ->all();
    }
}
