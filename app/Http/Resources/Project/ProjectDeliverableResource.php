<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Http\Resources\Employee\Employee\EmployeeResource;
use App\Models\Project\ProjectDeliverable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectDeliverableResource extends JsonResource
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
            'name' => $this->name,
            'description' => $this->description,
            'milestone_id' => $this->milestone_id,
            'milestone' => $this->whenLoaded('milestone', fn () => $this->milestone ? ['id' => $this->milestone->id, 'name' => $this->milestone->name] : null),
            'owner_id' => $this->owner_id,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? new EmployeeResource($this->owner) : null),
            'due_date' => $this->due_date?->toDateString(),
            'is_overdue' => $this->resource->isOverdue(),
            'status' => ['value' => $this->status, 'label' => ProjectDeliverable::STATUSES[$this->status] ?? $this->status],
            'submitted_at' => $this->submitted_at,
            'decided_at' => $this->decided_at,
            'decidedBy' => $this->whenLoaded('decidedBy', fn () => $this->decidedBy ? new CreatedOrUpdatedByResource($this->decidedBy) : null),
            'decision_note' => $this->decision_note,
            'abilities' => $this->when($this->resource->abilities !== null, fn () => $this->resource->abilities),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
