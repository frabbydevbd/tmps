<?php

namespace App\Http\Controllers\v1\Authentication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\DisableTwoFactorRequest;
use App\Http\Requests\Authentication\TwoFactorCodeRequest;
use App\Http\Requests\Authentication\VerifyPasswordRequest;
use App\Services\Authentication\TwoFactorAuthenticationService;
use Illuminate\Http\JsonResponse;

class TwoFactorAuthController extends Controller
{
    public function __construct(protected TwoFactorAuthenticationService $service) {}

    public function status(): JsonResponse
    {
        $user = auth('api')->user();

        return successResponse([
            'enabled' => $user->hasTwoFactorEnabled(),
            'confirmed_at' => $user->two_factor_confirmed_at,
        ]);
    }

    public function generateSecret(VerifyPasswordRequest $request): JsonResponse
    {
        $data = $this->service->generateSecret(auth('api')->user(), $request->validated()['password']);

        return successResponse($data);
    }

    public function enable(TwoFactorCodeRequest $request): JsonResponse
    {
        $recoveryCodes = $this->service->enable(auth('api')->user(), $request->validated()['code']);

        return successResponse(['recovery_codes' => $recoveryCodes], 'Two-factor authentication enabled successfully.');
    }

    public function disable(DisableTwoFactorRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->service->disable(auth('api')->user(), $data['password'], $data['code']);

        return successResponse([], 'Two-factor authentication disabled successfully.');
    }

    public function regenerateRecoveryCodes(VerifyPasswordRequest $request): JsonResponse
    {
        $recoveryCodes = $this->service->regenerateRecoveryCodes(auth('api')->user(), $request->validated()['password']);

        return successResponse(['recovery_codes' => $recoveryCodes], 'Recovery codes regenerated successfully.');
    }
}
