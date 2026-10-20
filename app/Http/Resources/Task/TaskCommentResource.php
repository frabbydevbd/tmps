<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskCommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $access = $this->resource->mentionAccess;

        return [
            'id' => $this->id,
            'task_id' => $this->task_id,
            'parent_id' => $this->parent_id,
            'body' => $this->body,
            'is_deleted' => $this->resource->isDeleted(),
            'user' => $this->whenLoaded('user', fn () => $this->user ? new CreatedOrUpdatedByResource($this->user) : null),
            'mentions' => $this->whenLoaded('mentions', fn () => $this->mentions->map(fn ($employee) => [
                'id' => $employee->id,
                'name' => $employee->name,
                ...($access !== null ? ['can_access' => $access[$employee->id] ?? false] : []),
            ])->values()),
            'replies' => self::collection($this->whenLoaded('replies')),
            'abilities' => $this->when($this->resource->abilities !== null, fn () => $this->resource->abilities),
            'edited_at' => $this->edited_at,
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
        ];
    }
}
