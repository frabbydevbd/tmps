<?php

namespace App\Http\Resources\Task;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Http\Resources\Employee\Employee\EmployeeResource;
use App\Models\Task\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = fn ($model) => $model ? ['id' => $model->id, 'name' => $model->name] : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->when(isset($this->description), $this->description),
            'acceptance_criteria' => $this->when(isset($this->acceptance_criteria), $this->acceptance_criteria),
            'priority' => $this->when(isset($this->priority), fn () => [
                'value' => $this->priority,
                'label' => Task::PRIORITIES[$this->priority] ?? null,
            ]),
            'company_id' => $this->when(isset($this->company_id), $this->company_id),
            'branch_id' => $this->when(isset($this->company_id), $this->branch_id),
            'department_id' => $this->when(isset($this->company_id), $this->department_id),
            'team_id' => $this->when(isset($this->company_id), $this->team_id),
            'parent_id' => $this->parent_id,
            'assignee_id' => $this->assignee_id,
            'task_status_id' => $this->task_status_id,
            'company' => $this->whenLoaded('company', fn () => $summary($this->company)),
            'branch' => $this->whenLoaded('branch', fn () => $summary($this->branch)),
            'department' => $this->whenLoaded('department', fn () => $summary($this->department)),
            'team' => $this->whenLoaded('team', fn () => $summary($this->team)),
            'status' => $this->whenLoaded('status', fn () => new TaskStatusResource($this->status)),
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'code' => $this->parent->code,
                'title' => $this->parent->title,
            ] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? new EmployeeResource($this->assignee) : null),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
            ])->values()),
            'members' => EmployeeResource::collection($this->whenLoaded('members')),
            'followers' => EmployeeResource::collection($this->whenLoaded('followers')),
            'subtasks' => self::collection($this->whenLoaded('children')),
            'allowed_statuses' => $this->when(
                $this->resource->allowedStatusOptions !== null,
                fn () => TaskStatusResource::collection($this->resource->allowedStatusOptions),
            ),
            'subtasks_count' => $this->when(isset($this->subtasks_count), $this->subtasks_count),
            'open_subtasks_count' => $this->when(isset($this->open_subtasks_count), $this->open_subtasks_count),
            'progress' => $this->when($this->resource->progress() !== null, fn () => $this->resource->progress()),
            'checklist' => TaskChecklistItemResource::collection($this->whenLoaded('checklistItems')),
            'is_blocked' => $this->when(isset($this->open_blockers_count), fn () => $this->open_blockers_count > 0),
            'open_blockers_count' => $this->when(isset($this->open_blockers_count), $this->open_blockers_count),
            'blocked_by' => $this->whenLoaded('blockedBy', fn () => $this->dependencySummaries($this->blockedBy)),
            'blocking' => $this->whenLoaded('blocking', fn () => $this->dependencySummaries($this->blocking)),
            'hidden_blockers_count' => $this->when(
                isset($this->all_blockers_count) && $this->relationLoaded('blockedBy'),
                fn () => $this->all_blockers_count - $this->blockedBy->count(),
            ),
            'start_date' => $this->start_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'estimate_minutes' => $this->when(isset($this->company_id), $this->estimate_minutes),
            'completed_at' => $this->when(isset($this->company_id), $this->completed_at),
            'is_overdue' => $this->whenLoaded('status', fn () => $this->isOverdue()),
            'origin_type' => $this->when(isset($this->origin_type), $this->origin_type),
            'origin_id' => $this->when(isset($this->origin_type), $this->origin_id),
            'archived_at' => $this->archived_at,
            'archivedBy' => $this->whenLoaded('archivedBy', fn () => $this->archivedBy ? new CreatedOrUpdatedByResource($this->archivedBy) : null),
            'lock_version' => $this->when(isset($this->lock_version), $this->lock_version),
            'abilities' => $this->when(isset($this->abilities), fn () => $this->abilities),
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy ? new CreatedOrUpdatedByResource($this->updatedBy) : null),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dependencySummaries($tasks): array
    {
        return $tasks->map(fn (Task $task) => [
            'id' => $task->id,
            'code' => $task->code,
            'title' => $task->title,
            'due_date' => $task->due_date?->toDateString(),
            'status' => $task->status ? new TaskStatusResource($task->status) : null,
            'is_open' => ! $task->isArchived() && ! $task->status?->isClosed(),
        ])->values()->all();
    }
}
