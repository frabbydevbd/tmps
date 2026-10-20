<?php

namespace App\Http\Resources\Meeting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An action item the signed-in person owns, with the meeting it came from.
 * A converted task shows its details only when the person may open it.
 */
class MyActionItemResource extends JsonResource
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
            'title' => $this->title,
            'due_date' => $this->due_date?->toDateString(),
            'converted_at' => $this->converted_at,
            'meeting' => $this->meeting ? [
                'id' => $this->meeting->id,
                'code' => $this->meeting->code,
                'title' => $this->meeting->title,
                'starts_at' => $this->meeting->starts_at->toIso8601String(),
                'timezone' => $this->meeting->timezone,
            ] : null,
            'task' => $this->task ? [
                'id' => $this->task->id,
                'code' => $this->task->code,
                ...($this->resource->taskIsVisible ? [
                    'title' => $this->task->title,
                    'status' => $this->task->status?->only(['name', 'color', 'category']),
                    'can_view' => true,
                ] : ['can_view' => false]),
            ] : null,
        ];
    }
}
