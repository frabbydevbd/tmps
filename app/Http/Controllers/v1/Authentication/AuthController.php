<?php

namespace App\Http\Controllers\v1\Authentication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\AuthRequest;
use App\Http\Requests\Authentication\ChangePasswordRequest;
use App\Http\Requests\Authentication\ForgotPasswordRequest;
use App\Http\Requests\Authentication\ResetPasswordRequest;
use App\Http\Requests\Authentication\TwoFactorChallengeRequest;
use App\Services\Authentication\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class AuthController extends Controller
{
    public function __construct(protected AuthService $service) {}

    public function loginProcess(): RedirectResponse
    {
        return $this->service->loginProcess();
    }

    public function loginWithSSO(): JsonResponse
    {
        $data = $this->service->loginWithSSO();

        return successResponse($data, 'Successfully login');
    }

    public function login(AuthRequest $request): JsonResponse
    {
        $data = $this->service->loginWithEmail($request->validated());

        if (! empty($data['two_factor_required'])) {
            return successResponse($data, 'Two-factor authentication code required.');
        }

        return successResponse($data, 'Successfully login');
    }

    public function twoFactorChallenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        $data = $this->service->loginTwoFactorChallenge($request->validated());

        return successResponse($data, 'Successfully login');
    }

    public function logout(): JsonResponse
    {
        $message = $this->service->logout();

        return successResponse([], $message);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $message = $this->service->sendResetLinkEmail($request->validated());

        return successResponse([], $message);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $message = $this->service->resetPassword($request->validated());

        return successResponse([], $message);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $message = $this->service->changePassword(auth('api')->user(), $request->validated());

        return successResponse([], $message);
    }

    public function check(): JsonResponse
    {
        $status = $this->service->check();

        return response()->json([
            'status' => $status,
        ], 200);
    }

    public function permissions(): JsonResponse
    {
        $permissions = $this->service->permissions();

        return response()->json([
            'permissions' => $permissions,
        ], 200);
    }
}
