<?php

namespace App\Http\Controllers\v1\Employee\Employee;

use Illuminate\Http\Request;
use App\Models\Employee\Employee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\Employee\EmployeeBasicInfoRequest;
use App\Services\Employee\Employee\EmployeeService;
use App\Http\Requests\Employee\Employee\EmployeeRequest;
use App\Http\Resources\Employee\Employee\EmployeeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class EmployeeController extends Controller
{
   protected EmployeeService $service;

   public function __construct(EmployeeService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllEmployee($request->all());
      return EmployeeResource::collection($data);
   }

   public function store(EmployeeRequest $request): JsonResponse
   {
      $data = $this->service->storeEmployee($request->validated());
      return successResponse(new EmployeeResource($data), 'Successfully created.', 201);
   }

   public function show(Employee $employee): JsonResponse
   {
      $this->service->showEmployee($employee);
      return successResponse(new EmployeeResource($employee));
   }

   public function update(EmployeeBasicInfoRequest $request, int $employee): JsonResponse
   {
      $data = $this->service->updateEmployee($employee, $request->validated());
      return successResponse(new EmployeeResource($data), 'Successfully updated.');
   }
}
