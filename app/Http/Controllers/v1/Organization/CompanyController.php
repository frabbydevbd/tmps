<?php

namespace App\Http\Controllers\v1\Organization;

use Illuminate\Http\Request;
use App\Models\Organization\Company;
use App\Http\Controllers\Controller;
use App\Services\Organization\CompanyService;
use App\Http\Requests\Organization\CompanyRequest;
use App\Http\Resources\Organization\CompanyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class CompanyController extends Controller
{
   protected CompanyService $service;

   public function __construct(CompanyService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllCompany($request->all());
      return CompanyResource::collection($data);
   }

   public function store(CompanyRequest $request): JsonResponse
   {
      $data = $this->service->storeCompany($request->validated());
      return successResponse(new CompanyResource($data), 'Successfully created.', 201);
   }

   public function show(Company $company): JsonResponse
   {
      $data = $this->service->showCompany($company);
      return successResponse(new CompanyResource($data));
   }

   public function update(CompanyRequest $request, Company $company): JsonResponse
   {
      $this->service->updateCompany($request->validated(), $company);
      return successResponse(new CompanyResource($company), 'Successfully updated.');
   }

   public function destroy(Company $company): JsonResponse
   {
      $this->service->destroyCompany($company);
      return successResponse(new CompanyResource($company), 'Successfully deleted');
   }

   public function getActiveCompany(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveCompany();
      return CompanyResource::collection($data);
   }
}