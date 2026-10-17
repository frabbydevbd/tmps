<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskChecklistItemResource extends JsonResource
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
            'task_id' => $this->task_id,
            'title' => $this->title,
            'is_completed' => $this->is_completed,
            'completed_at' => $this->completed_at,
            'completedBy' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? new CreatedOrUpdatedByResource($this->completedBy) : null),
            'display_order' => $this->display_order,
        ];
    }
}
