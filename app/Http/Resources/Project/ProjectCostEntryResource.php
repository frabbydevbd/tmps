<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Models\Project\ProjectCostEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectCostEntryResource extends JsonResource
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
            'project_id' => $this->project_id,
            'category' => ['value' => $this->category, 'label' => ProjectCostEntry::CATEGORIES[$this->category] ?? $this->category],
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'incurred_on' => $this->incurred_on?->toDateString(),
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'created_at' => $this->created_at,
        ];
    }
}
