<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Models\Task\TaskCustomField;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskCustomFieldResource extends JsonResource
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
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn () => $this->company ? ['id' => $this->company->id, 'name' => $this->company->name] : null),
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => TaskCustomField::TYPES[$this->type] ?? $this->type,
            'options' => $this->options ?? [],
            'help_text' => $this->help_text,
            'display_order' => $this->display_order,
            'is_active' => $this->is_active,
            'values_count' => $this->when(isset($this->values_count), $this->values_count),
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy ? new CreatedOrUpdatedByResource($this->updatedBy) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
