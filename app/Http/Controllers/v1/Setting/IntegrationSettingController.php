<?php

namespace App\Http\Controllers\v1\Setting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\IntegrationSettingRequest;
use App\Http\Requests\Setting\IntegrationTestRequest;
use App\Services\Setting\IntegrationConnectionTester;
use App\Services\Setting\IntegrationSettingService;
use Illuminate\Http\JsonResponse;

class IntegrationSettingController extends Controller
{
    public function __construct(
        protected IntegrationSettingService $service,
        protected IntegrationConnectionTester $tester,
    ) {}

    public function index(): JsonResponse
    {
        return successResponse($this->service->getAllIntegrations());
    }

    public function update(IntegrationSettingRequest $request, string $group): JsonResponse
    {
        $data = $this->service->updateIntegration(
            $group,
            $request->validated('values') ?? [],
            $request->validated('clear') ?? [],
        );

        return successResponse($data, 'Settings saved.');
    }

    public function test(IntegrationTestRequest $request, string $group): JsonResponse
    {
        $message = $this->tester->test($group, $request->validated(), auth('api')->user());

        return successResponse($this->service->showIntegration($group), $message);
    }
}
