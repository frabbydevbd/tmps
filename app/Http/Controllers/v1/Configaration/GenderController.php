<?php

namespace App\Http\Controllers\v1\Configaration;

use Illuminate\Http\Request;
use App\Models\Configaration\Gender;
use App\Http\Controllers\Controller;
use App\Services\Configaration\GenderService;
use App\Http\Requests\Configaration\GenderRequest;
use App\Http\Resources\Configaration\GenderResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class GenderController extends Controller
{
   protected GenderService $service;

   public function __construct(GenderService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllGender($request->all());
      return GenderResource::collection($data);
   }

   public function store(GenderRequest $request): JsonResponse
   {
      $data = $this->service->storeGender($request->validated());
      return successResponse(new GenderResource($data), 'Successfully created.', 201);
   }

   public function show(Gender $gender): JsonResponse
   {
      $this->service->showGender($gender);
      return successResponse(new GenderResource($gender));
   }

   public function update(GenderRequest $request, Gender $gender): JsonResponse
   {
      $this->service->updateGender($request->validated(), $gender);
      return successResponse(new GenderResource($gender), 'Successfully updated.');
   }

   public function destroy(Gender $gender): JsonResponse
   {
      $this->service->destroyGender($gender);
      return successResponse(new GenderResource($gender), 'Successfully deleted');
   }

   public function getActiveGender(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveGender();
      return GenderResource::collection($data);
   }

   public function rearrange(Request $request): JsonResponse
   {
      $data = $request->validate([
         'gender_ids' => 'required|array',
         'gender_ids.*' => 'integer|exists:genders,id',
      ]);
      $message = $this->service->rearrangeGender($data);
      return successResponse(null, $message);
   }
}