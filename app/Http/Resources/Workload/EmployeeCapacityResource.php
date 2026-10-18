<?php

namespace App\Http\Resources\Workload;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeCapacityResource extends JsonResource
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
            'effective_from' => $this->effective_from?->toDateString(),
            'daily_minutes' => $this->daily_minutes,
            'working_days' => array_values($this->working_days ?? []),
            'weekly_minutes' => $this->weeklyMinutes(),
            'note' => $this->note,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->only(['id', 'name', 'image'])),
            'updated_by' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy?->only(['id', 'name', 'image'])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
