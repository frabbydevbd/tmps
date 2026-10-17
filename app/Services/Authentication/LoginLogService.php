<?php

namespace App\Services\Authentication;

use App\Exceptions\ApiException;
use App\Models\Authentication\LoginLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Token;

class LoginLogService
{
    public function recordLogin(User $user, string $accessTokenId): LoginLog
    {
        $agent = $this->parseUserAgent(request()->userAgent());

        return LoginLog::create([
            'user_id' => $user->id,
            'access_token_id' => $accessTokenId,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'device' => $agent['device'],
            'platform' => $agent['platform'],
            'browser' => $agent['browser'],
            'login_at' => now(),
        ]);
    }

    public function markLoggedOut(string $accessTokenId): void
    {
        LoginLog::where('access_token_id', $accessTokenId)
            ->whereNull('logged_out_at')
            ->update(['logged_out_at' => now()]);
    }

    public function getLoginLogs(User $user, array $data): Collection
    {
        if (! Hash::check($data['password'], $user->password)) {
            throw new ApiException('The provided password is incorrect.', 422);
        }

        $currentTokenId = $user->token()->id;

        return LoginLog::where('user_id', $user->id)
            ->orderByDesc('login_at')
            ->limit(50)
            ->get()
            ->each(function (LoginLog $log) use ($currentTokenId) {
                $log->is_current_device = $log->access_token_id === $currentTokenId;
            });
    }

    public function logoutDevice(User $user, LoginLog $loginLog): string
    {
        if ($loginLog->user_id !== $user->id) {
            throw new ApiException('Unauthorized', 403);
        }

        $token = Token::find($loginLog->access_token_id);
        if ($token) {
            $token->refreshToken?->revoke();
            $token->revoke();
        }

        $loginLog->update(['logged_out_at' => now()]);

        return 'Device logged out successfully.';
    }

    public function revokeOtherDevices(User $user, string $currentTokenId): void
    {
        $this->revokeDevices($user, $currentTokenId);
    }

    public function revokeAllDevices(User $user): void
    {
        $this->revokeDevices($user);
    }

    private function revokeDevices(User $user, ?string $exceptTokenId = null): void
    {
        LoginLog::where('user_id', $user->id)
            ->when($exceptTokenId, fn ($query) => $query->where('access_token_id', '!=', $exceptTokenId))
            ->whereNull('logged_out_at')
            ->get()
            ->each(function (LoginLog $log) {
                $token = Token::find($log->access_token_id);
                if ($token) {
                    $token->refreshToken?->revoke();
                    $token->revoke();
                }

                $log->update(['logged_out_at' => now()]);
            });
    }

    /**
     * @return array{device: string, platform: string, browser: string}
     */
    private function parseUserAgent(?string $userAgent): array
    {
        $userAgent ??= '';

        $platform = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $userAgent) => 'iOS',
            (bool) preg_match('/Android/i', $userAgent) => 'Android',
            (bool) preg_match('/Macintosh|Mac OS X/i', $userAgent) => 'macOS',
            (bool) preg_match('/Windows/i', $userAgent) => 'Windows',
            (bool) preg_match('/Linux/i', $userAgent) => 'Linux',
            default => 'Unknown',
        };

        $browser = match (true) {
            (bool) preg_match('/Edg\//i', $userAgent) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $userAgent) => 'Opera',
            (bool) preg_match('/Chrome\//i', $userAgent) => 'Chrome',
            (bool) preg_match('/Firefox\//i', $userAgent) => 'Firefox',
            (bool) preg_match('/Safari\//i', $userAgent) => 'Safari',
            default => 'Unknown',
        };

        return [
            'device' => trim("{$browser} on {$platform}"),
            'platform' => $platform,
            'browser' => $browser,
        ];
    }
}
