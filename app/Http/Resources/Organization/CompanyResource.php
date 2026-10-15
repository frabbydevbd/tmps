<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\CreatedOrUpdatedByResource;

class CompanyResource extends JsonResource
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
            'slug' => $this->when($this->slug, $this->slug),
            'legal_name' => $this->when($this->legal_name, $this->legal_name),
            'registration_number' => $this->when($this->registration_number, $this->registration_number),
            'tax_id' => $this->when($this->tax_id, $this->tax_id),
            'industry' => $this->when($this->industry, $this->industry),
            'logo' => $this->when($this->logo, fn() => asset($this->logo)),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'createdBy' => $this->whenLoaded('createdBy', fn() => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn() => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
