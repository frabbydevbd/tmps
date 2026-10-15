<?php

namespace App\Http\Controllers\v1\Organization;

use Illuminate\Http\Request;
use App\Models\Organization\Branch;
use App\Http\Controllers\Controller;
use App\Services\Organization\BranchService;
use App\Http\Requests\Organization\BranchRequest;
use App\Http\Resources\Organization\BranchResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BranchController extends Controller
{
   protected BranchService $service;

   public function __construct(BranchService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllBranch($request->all());
      return BranchResource::collection($data);
   }

   public function store(BranchRequest $request): JsonResponse
   {
      $data = $this->service->storeBranch($request->validated());
      return successResponse(new BranchResource($data), 'Successfully created.', 201);
   }

   public function show(Branch $branch): JsonResponse
   {
      $this->service->showBranch($branch);
      return successResponse(new BranchResource($branch));
   }

   public function update(BranchRequest $request, Branch $branch): JsonResponse
   {
      $this->service->updateBranch($request->validated(), $branch);
      return successResponse(new BranchResource($branch), 'Successfully updated.');
   }

   public function destroy(Branch $branch): JsonResponse
   {
      $this->service->destroyBranch($branch);
      return successResponse(new BranchResource($branch), 'Successfully deleted');
   }

   public function getActiveBranch(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveBranch();
      return BranchResource::collection($data);
   }

   public function getBranchesByCompany(int $company): ResourceCollection | JsonResponse
   {
      $data = $this->service->getBranchesByCompany($company);
      return BranchResource::collection($data);
   }
}