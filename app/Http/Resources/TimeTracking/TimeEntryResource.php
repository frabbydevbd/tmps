<?php

namespace App\Http\Resources\TimeTracking;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TimeEntryResource extends JsonResource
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
            'employee_id' => $this->employee_id,
            'task_id' => $this->task_id,
            'task' => $this->whenLoaded('task', fn () => $this->task?->only(['id', 'code', 'title', 'estimate_minutes'])),
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project', fn () => $this->project?->only(['id', 'code', 'name'])),
            'work_date' => $this->work_date?->toDateString(),
            'minutes' => $this->minutes,
            'is_billable' => $this->is_billable,
            'description' => $this->description,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
