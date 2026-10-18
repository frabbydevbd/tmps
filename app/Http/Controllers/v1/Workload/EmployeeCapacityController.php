<?php

namespace App\Http\Controllers\v1\Workload;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workload\EmployeeCapacityRequest;
use App\Http\Resources\Workload\EmployeeCapacityResource;
use App\Models\Employee\Employee;
use App\Models\Workload\EmployeeCapacity;
use App\Services\Workload\EmployeeCapacityService;
use Illuminate\Http\JsonResponse;

class EmployeeCapacityController extends Controller
{
    public function __construct(protected EmployeeCapacityService $service) {}

    public function index(Employee $employee): JsonResponse
    {
        $data = $this->service->getAllEmployeeCapacity($employee);

        return successResponse([
            'records' => EmployeeCapacityResource::collection($data['records']),
            'current' => $data['current'],
            'default' => $data['default'],
        ]);
    }

    public function store(EmployeeCapacityRequest $request, Employee $employee): JsonResponse
    {
        $data = $this->service->storeEmployeeCapacity($employee, $request->validated());

        return successResponse(new EmployeeCapacityResource($data), 'Capacity saved.', 201);
    }

    public function update(EmployeeCapacityRequest $request, EmployeeCapacity $capacity): JsonResponse
    {
        $data = $this->service->updateEmployeeCapacity($request->validated(), $capacity);

        return successResponse(new EmployeeCapacityResource($data), 'Capacity updated.');
    }

    public function destroy(EmployeeCapacity $capacity): JsonResponse
    {
        $this->service->destroyEmployeeCapacity($capacity);

        return successResponse(null, 'Capacity deleted.');
    }
}
