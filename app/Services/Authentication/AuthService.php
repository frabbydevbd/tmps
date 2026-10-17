<?php

namespace App\Services\Authentication;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use SSO;

class AuthService
{
    const ERROR_CREDENTIAL_DID_NOT_MATCH = 'Credentials did not match!';

    const ERROR_SOMETHING_WAS_WRONG = 'Something was wrong!';

    const TWO_FACTOR_CACHE_PREFIX = 'two_factor_challenge:';

    const TWO_FACTOR_CHALLENGE_TTL = 5;

    public function __construct(
        protected LoginLogService $loginLogService,
        protected TwoFactorAuthenticationService $twoFactorService,
    ) {}

    public function loginProcess(): RedirectResponse
    {
        return SSO::process()->redirect();
    }

    public function loginWithSSO(): array
    {
        $data = SSO::user();
        if ($data) {
            $user = User::where(['username' => $data['employee_id'], 'is_active' => true])->first();
            if ($user && Auth::guard('web')->loginUsingId($user->id)) {
                return $this->setCredential($user);
            }
            throw new ApiException('Unauthorized', 403);
        }
        throw new ApiException(self::ERROR_CREDENTIAL_DID_NOT_MATCH, 404);
    }

    public function loginWithEmail(array $data): array
    {
        if (auth('web')->attempt([
            'email' => $data['email'],
            'password' => $data['password'],
            'is_active' => true,
        ], $data['remember'])) {
            $user = auth('web')->user();

            if ($user->hasTwoFactorEnabled()) {
                return $this->issueTwoFactorChallenge($user);
            }

            return $this->setCredential($user);
        }
        throw new ApiException(self::ERROR_CREDENTIAL_DID_NOT_MATCH, 404);
    }

    public function loginTwoFactorChallenge(array $data): array
    {
        $cacheKey = self::TWO_FACTOR_CACHE_PREFIX.$data['challenge_token'];
        $userId = Cache::get($cacheKey);

        if (! $userId) {
            throw new ApiException('This two-factor challenge has expired. Please login again.', 422);
        }

        $user = User::where(['id' => $userId, 'is_active' => true])->first();

        if (! $user || ! $this->twoFactorService->verifyCode($user, $data['code'])) {
            throw new ApiException('The provided two-factor code is invalid.', 422);
        }

        Cache::forget($cacheKey);

        return $this->setCredential($user);
    }

    private function issueTwoFactorChallenge(User $user): array
    {
        $token = Str::random(64);

        Cache::put(
            self::TWO_FACTOR_CACHE_PREFIX.$token,
            $user->id,
            now()->addMinutes(self::TWO_FACTOR_CHALLENGE_TTL)
        );

        return [
            'two_factor_required' => true,
            'challenge_token' => $token,
        ];
    }

    private function setCredential(object $user): array
    {
        $employee = Employee::with(['designation'])
            ->find($user->employee_id);
        $data = [];
        $data['role'] = $user->role->name;
        $data['name'] = $user->name;
        $data['email'] = $user->email;
        $data['designation'] = $employee?->designation?->name ?? 'System Admin';
        $data['employee_id'] = $employee?->code;
        $data['image'] = asset($employee?->image ?? 'default.jpg');
        $tokenResult = $user->createToken('tokenName');
        $data['token'] = $tokenResult->accessToken;

        $this->loginLogService->recordLogin($user, $tokenResult->token->id);

        return $data;
    }

    public function logout(): string
    {
        $token = auth('api')->user()->token();
        $this->loginLogService->markLoggedOut($token->id);
        $token->revoke();

        return 'Successfully logged out.';
    }

    public function sendResetLinkEmail(array $data): string
    {
        $status = Password::sendResetLink([
            'email' => $data['email'],
            'is_active' => true,
        ]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw new ApiException(__($status), 404);
        }

        return __($status);
    }

    public function resetPassword(array $data): string
    {
        $status = Password::reset(
            $data,
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));
                $user->save();

                $this->loginLogService->revokeAllDevices($user);
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException(__($status), 404);
        }

        return __($status);
    }

    public function changePassword(User $user, array $data): string
    {
        if (! Hash::check($data['current_password'], $user->password)) {
            throw new ApiException('The provided password is incorrect.', 422);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
        ])->save();

        $this->loginLogService->revokeOtherDevices($user, $user->token()->id);

        return 'Password changed successfully. You have been logged out of all other devices.';
    }

    public function check(): bool
    {
        if (auth('api')->check()) {
            return true;
        }

        return false;
    }

    public function permissions(): Collection
    {
        return getMyPermissions(auth('api')->user()->role_id)->select('slug');
    }
}
