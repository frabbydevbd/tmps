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
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'code' => $this->project->code,
                'name' => $this->project->name,
            ] : null),
            'milestone_id' => $this->milestone_id,
            'milestone' => $this->whenLoaded('milestone', fn () => $this->milestone ? [
                'id' => $this->milestone->id,
                'name' => $this->milestone->name,
                'due_date' => $this->milestone->due_date?->toDateString(),
                'is_completed' => $this->milestone->isCompleted(),
            ] : null),
            'assignee_id' => $this->assignee_id,
            'reviewer_id' => $this->reviewer_id,
            'task_status_id' => $this->task_status_id,
            'company' => $this->whenLoaded('company', fn () => $summary($this->company)),
            'org_units' => $this->whenLoaded('orgUnits', fn () => $this->orgUnits->map(fn ($unit) => [
                'id' => $unit->id,
                'source' => $unit->source,
                'employee' => $summary($unit->employee),
                'company' => $summary($unit->company),
                'branch' => $summary($unit->branch),
                'department' => $summary($unit->department),
                'team' => $summary($unit->team),
            ])->values()),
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
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? new EmployeeResource($this->reviewer) : null),
            'latest_review' => $this->when(
                $this->resource->relationLoaded('reviewer'),
                fn () => $this->resource->latestReview ? new TaskActivityResource($this->resource->latestReview) : null,
            ),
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
            'comments_count' => $this->when(isset($this->comments_count), $this->comments_count),
            'custom_fields' => $this->when($this->resource->customFieldValues !== null, fn () => $this->resource->customFieldValues),
            'attachments_count' => $this->when(isset($this->attachments_count), $this->attachments_count),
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
            'story_points' => $this->when(isset($this->company_id), $this->story_points),
            'logged_minutes' => $this->when(array_key_exists('logged_minutes', $this->resource->getAttributes()), fn () => (int) $this->logged_minutes),
            'completed_at' => $this->when(isset($this->company_id), $this->completed_at),
            'is_overdue' => $this->whenLoaded('status', fn () => $this->isOverdue()),
            'origin_type' => $this->when(isset($this->origin_type), $this->origin_type),
            'origin_id' => $this->when(isset($this->origin_type), $this->origin_id),
            'recurrence_id' => $this->when(isset($this->origin_type), $this->recurrence_id),
            'occurrence_date' => $this->when(isset($this->occurrence_date), fn () => $this->occurrence_date?->toDateString()),
            'recurrence' => $this->whenLoaded('recurrence', fn () => $this->recurrence ? [
                'id' => $this->recurrence->id,
                'summary' => $this->recurrence->summary(),
                'source_task_id' => $this->recurrence->source_task_id,
                'frequency' => $this->recurrence->frequency,
                'interval' => $this->recurrence->interval,
                'weekdays' => $this->recurrence->weekdays,
                'month_day' => $this->recurrence->month_day,
                'timezone' => $this->recurrence->timezone,
                'start_date' => $this->recurrence->start_date->toDateString(),
                'end_type' => $this->recurrence->end_type,
                'end_date' => $this->recurrence->end_date?->toDateString(),
                'max_occurrences' => $this->recurrence->max_occurrences,
                'generate_when' => $this->recurrence->generate_when,
                'lead_days' => $this->recurrence->lead_days,
                'occurrences_count' => $this->recurrence->occurrences_count,
                'last_occurrence_date' => $this->recurrence->last_occurrence_date?->toDateString(),
                'next_occurrence_date' => $this->recurrence->next_occurrence_date?->toDateString(),
                'is_active' => $this->recurrence->is_active,
            ] : null),
            'occurrences' => $this->when($this->resource->seriesOccurrences !== null, fn () => $this->resource->seriesOccurrences->map(fn (Task $occurrence) => [
                'id' => $occurrence->id,
                'code' => $occurrence->code,
                'occurrence_date' => $occurrence->occurrence_date?->toDateString(),
                'due_date' => $occurrence->due_date?->toDateString(),
                'status' => $occurrence->status ? new TaskStatusResource($occurrence->status) : null,
                'archived_at' => $occurrence->archived_at,
            ])->values()),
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
