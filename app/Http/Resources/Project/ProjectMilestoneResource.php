<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectMilestoneResource extends JsonResource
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
            'due_date' => $this->due_date?->toDateString(),
            'is_completed' => $this->resource->isCompleted(),
            'is_overdue' => $this->resource->isOverdue(),
            'completed_at' => $this->completed_at,
            'completedBy' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? new CreatedOrUpdatedByResource($this->completedBy) : null),
            'task_stats' => $this->when($this->resource->taskStats !== null, fn () => $this->resource->taskStats),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
