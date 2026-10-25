<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectTemplateResource extends JsonResource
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
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn () => $this->company ? ['id' => $this->company->id, 'name' => $this->company->name] : null),
            'name' => $this->name,
            'description' => $this->description,
            'counts' => $this->resource->counts(),
            'milestones' => collect($this->structure['milestones'] ?? [])->map(fn (array $milestone) => [
                'name' => $milestone['name'],
                'offset_days' => $milestone['offset_days'] ?? null,
            ])->values(),
            'source_project' => $this->whenLoaded('sourceProject', fn () => $this->sourceProject ? [
                'id' => $this->sourceProject->id,
                'code' => $this->sourceProject->code,
                'name' => $this->sourceProject->name,
            ] : null),
            'is_active' => $this->is_active,
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
