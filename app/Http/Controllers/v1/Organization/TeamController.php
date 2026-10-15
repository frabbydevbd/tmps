<?php

namespace App\Http\Controllers\v1\Organization;

use Illuminate\Http\Request;
use App\Models\Organization\Team;
use App\Http\Controllers\Controller;
use App\Services\Organization\TeamService;
use App\Http\Requests\Organization\TeamRequest;
use App\Http\Resources\Organization\TeamResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TeamController extends Controller
{
   protected TeamService $service;

   public function __construct(TeamService $service)
   {
      $this->service = $service;
   }

   public function index(Request $request): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllTeam($request->all());
      return TeamResource::collection($data);
   }

   public function store(TeamRequest $request): JsonResponse
   {
      $data = $this->service->storeTeam($request->validated());
      return successResponse(new TeamResource($data), 'Successfully created.', 201);
   }

   public function show(Team $team): JsonResponse
   {
      $this->service->showTeam($team);
      return successResponse(new TeamResource($team));
   }

   public function update(TeamRequest $request, Team $team): JsonResponse
   {
      $this->service->updateTeam($request->validated(), $team);
      return successResponse(new TeamResource($team), 'Successfully updated.');
   }

   public function destroy(Team $team): JsonResponse
   {
      $this->service->destroyTeam($team);
      return successResponse(new TeamResource($team), 'Successfully deleted');
   }

   public function getActiveTeam(): ResourceCollection | JsonResponse
   {
      $data = $this->service->getAllActiveTeam();
      return TeamResource::collection($data);
   }
}