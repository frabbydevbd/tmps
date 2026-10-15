<?php

namespace App\Http\Resources\Configaration;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\CreatedOrUpdatedByResource;

class GenderResource extends JsonResource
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
            'name' => $this->when($this->name, $this->name),
            'description' => $this->when($this->description, $this->description),
            'display_order' => $this->when(isset($this->display_order), $this->display_order),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'createdBy' => $this->whenLoaded('createdBy', fn() => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn() => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
