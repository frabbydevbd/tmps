<?php

namespace App\Http\Resources\Task;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskSavedViewResource extends JsonResource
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
            'name' => $this->name,
            'layout' => $this->layout,
            'group_by' => $this->group_by,
            'filters' => (object) ($this->filters ?? []),
            'columns' => $this->columns,
            'audience' => $this->audience ? [
                'type' => $this->audience,
                'id' => $this->audience_id,
                'name' => $this->audience_name,
            ] : null,
            'is_mine' => $this->user_id === auth('api')->id(),
            'owner' => $this->whenLoaded('user', fn () => $this->user?->only(['id', 'name'])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
