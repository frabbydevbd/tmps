<?php

namespace App\Http\Controllers\v1\Organization;

use Illuminate\Http\Request;
use App\Models\Organization\Designation;
use App\Http\Controllers\Controller;
use App\Services\Organization\DesignationService;
use App\Http\Requests\Organization\DesignationRequest;
use App\Http\Resources\Organization\DesignationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class DesignationController extends Controller
{
   protected DesignationService $service;

   public function __construct(DesignationService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllDesignation($request->all());
      return DesignationResource::collection($data);
   }

   public function store(DesignationRequest $request): JsonResponse
   {
      $data = $this->service->storeDesignation($request->validated());
      return successResponse(new DesignationResource($data), 'Successfully created.', 201);
   }

   public function show(Designation $designation): JsonResponse
   {
      $this->service->showDesignation($designation);
      return successResponse(new DesignationResource($designation));
   }

   public function update(DesignationRequest $request, Designation $designation): JsonResponse
   {
      $this->service->updateDesignation($request->validated(), $designation);
      return successResponse(new DesignationResource($designation), 'Successfully updated.');
   }

   public function destroy(Designation $designation): JsonResponse
   {
      $this->service->destroyDesignation($designation);
      return successResponse(new DesignationResource($designation), 'Successfully deleted');
   }

   public function getActiveDesignation(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveDesignation();
      return DesignationResource::collection($data);
   }
}