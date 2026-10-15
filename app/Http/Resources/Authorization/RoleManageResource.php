<?php

namespace App\Http\Resources\Authorization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Http\Resources\Lead\Material\LeadChannelResource;

class RoleManageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'permissions' =>  $this->when($this->permission_id, $this->permission_id),
            'is_active' => $this->when($this->is_active, $this->is_active),
            'permissions_count' => $this->when(
                $this->permissions_count,
                $this->permissions_count
            ),
            'lead_channels_count' => $this->when($this->lead_channels_count, $this->lead_channels_count),
            'createdBy' => $this->whenLoaded('createdBy', fn() => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn() => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
