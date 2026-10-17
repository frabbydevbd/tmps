<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Models\Task\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskTemplateResource extends JsonResource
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
            'description' => $this->description,
            'task_title' => $this->task_title,
            'task_description' => $this->when(isset($this->priority), $this->task_description),
            'acceptance_criteria' => $this->when(isset($this->priority), $this->acceptance_criteria),
            'priority' => $this->when(isset($this->priority), fn () => [
                'value' => $this->priority,
                'label' => Task::PRIORITIES[$this->priority] ?? null,
            ]),
            'estimate_minutes' => $this->when(isset($this->priority), $this->estimate_minutes),
            'due_in_days' => $this->when(isset($this->priority), $this->due_in_days),
            'tags' => $this->when(isset($this->priority), fn () => $this->tags ?? []),
            'checklist' => $this->when(isset($this->priority), fn () => $this->checklist ?? []),
            'subtasks' => $this->when(isset($this->priority), fn () => $this->subtasks ?? []),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy ? new CreatedOrUpdatedByResource($this->updatedBy) : null),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
