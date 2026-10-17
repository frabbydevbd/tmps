<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Models\Task\TaskStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskStatusResource extends JsonResource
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
            'category' => $this->when(isset($this->category), $this->category),
            'category_label' => $this->when(isset($this->category), fn () => TaskStatus::CATEGORIES[$this->category] ?? $this->category),
            'color' => $this->when(isset($this->color), $this->color),
            'description' => $this->when($this->description, $this->description),
            'display_order' => $this->when(isset($this->display_order), $this->display_order),
            'is_default' => $this->when(isset($this->is_default), $this->is_default),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'next_statuses' => self::collection($this->whenLoaded('nextStatuses')),
            'createdBy' => $this->whenLoaded('createdBy', fn () => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
