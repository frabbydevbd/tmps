<?php

namespace App\Http\Controllers\v1\Organization;

use Illuminate\Http\Request;
use App\Models\Organization\Department;
use App\Http\Controllers\Controller;
use App\Services\Organization\DepartmentService;
use App\Http\Requests\Organization\DepartmentRequest;
use App\Http\Resources\Organization\DepartmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class DepartmentController extends Controller
{
   protected DepartmentService $service;

   public function __construct(DepartmentService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllDepartment($request->all());
      return DepartmentResource::collection($data);
   }

   public function store(DepartmentRequest $request): JsonResponse
   {
      $data = $this->service->storeDepartment($request->validated());
      return successResponse(new DepartmentResource($data), 'Successfully created.', 201);
   }

   public function show(Department $department): JsonResponse
   {
      $this->service->showDepartment($department);
      return successResponse(new DepartmentResource($department));
   }

   public function update(DepartmentRequest $request, Department $department): JsonResponse
   {
      $this->service->updateDepartment($request->validated(), $department);
      return successResponse(new DepartmentResource($department), 'Successfully updated.');
   }

   public function destroy(Department $department): JsonResponse
   {
      $this->service->destroyDepartment($department);
      return successResponse(new DepartmentResource($department), 'Successfully deleted');
   }

   public function getActiveDepartment(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveDepartment();
      return DepartmentResource::collection($data);
   }
}