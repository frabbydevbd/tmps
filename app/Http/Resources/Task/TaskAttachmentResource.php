<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskAttachmentResource extends JsonResource
{
    /**
     * Transform the resource into an array. Storage disk and path are never sent.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'task_id' => $this->task_id,
            'name' => $this->original_name,
            'extension' => $this->extension,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'is_inline' => $this->resource->isInline(),
            'uploadedBy' => $this->whenLoaded('uploadedBy', fn () => $this->uploadedBy ? new CreatedOrUpdatedByResource($this->uploadedBy) : null),
            'abilities' => $this->when($this->resource->abilities !== null, fn () => $this->resource->abilities),
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
        ];
    }
}
