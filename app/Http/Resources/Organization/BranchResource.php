<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\CreatedOrUpdatedByResource;

class BranchResource extends JsonResource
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
            'company_id' => $this->when($this->company_id, $this->company_id),
            'company' => $this->whenLoaded('company', fn() => new CompanyResource($this->company)),
            'name' => $this->when($this->name, $this->name),
            'code' => $this->when($this->code, $this->code),
            'address_line_one' => $this->when($this->address_line_one, $this->address_line_one),
            'address_line_two' => $this->when($this->address_line_two, $this->address_line_two),
            'city' => $this->when($this->city, $this->city),
            'state' => $this->when($this->state, $this->state),
            'postal_code' => $this->when($this->postal_code, $this->postal_code),
            'country' => $this->when($this->country, $this->country),
            'is_head_office' => $this->when(isset($this->is_head_office), $this->is_head_office),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'createdBy' => $this->whenLoaded('createdBy', fn() => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn() => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
