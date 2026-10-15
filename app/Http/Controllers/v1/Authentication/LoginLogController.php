<?php

namespace App\Http\Controllers\v1\Authentication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\VerifyPasswordRequest;
use App\Http\Resources\Authentication\LoginLogResource;
use App\Models\Authentication\LoginLog;
use App\Services\Authentication\LoginLogService;
use Illuminate\Http\JsonResponse;

class LoginLogController extends Controller
{
    public function __construct(protected LoginLogService $service) {}

    public function index(VerifyPasswordRequest $request): JsonResponse
    {
        $data = $this->service->getLoginLogs(auth('api')->user(), $request->validated());

        return successResponse(LoginLogResource::collection($data));
    }

    public function logout(LoginLog $loginLog): JsonResponse
    {
        $message = $this->service->logoutDevice(auth('api')->user(), $loginLog);

        return successResponse([], $message);
    }
}
