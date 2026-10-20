<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\CreatedOrUpdatedByResource;
use App\Http\Resources\Employee\Employee\EmployeeResource;
use App\Models\Project\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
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
            'name' => $this->name,
            'description' => $this->when(isset($this->company_id), $this->description),
            'status' => $this->when(isset($this->status), fn () => [
                'value' => $this->status,
                'label' => Project::STATUSES[$this->status] ?? $this->status,
            ]),
            'allowed_statuses' => $this->when(isset($this->status) && isset($this->company_id), fn () => collect(Project::TRANSITIONS[$this->status] ?? [])
                ->map(fn (string $status) => ['value' => $status, 'label' => Project::STATUSES[$status]])->values()),
            'company_id' => $this->when(isset($this->company_id), $this->company_id),
            'manager_id' => $this->when(isset($this->company_id), $this->manager_id),
            'company' => $this->whenLoaded('company', fn () => $summary($this->company)),
            'branch' => $this->whenLoaded('branch', fn () => $summary($this->branch)),
            'department' => $this->whenLoaded('department', fn () => $summary($this->department)),
            'manager' => $this->whenLoaded('manager', fn () => $this->manager ? new EmployeeResource($this->manager) : null),
            'members' => EmployeeResource::collection($this->whenLoaded('members')),
            'members_count' => $this->when(isset($this->members_count), $this->members_count),
            'planned_start_date' => $this->when(isset($this->company_id), fn () => $this->planned_start_date?->toDateString()),
            'planned_end_date' => $this->when(isset($this->company_id), fn () => $this->planned_end_date?->toDateString()),
            'actual_start_date' => $this->when(isset($this->company_id), fn () => $this->actual_start_date?->toDateString()),
            'actual_end_date' => $this->when(isset($this->company_id), fn () => $this->actual_end_date?->toDateString()),
            'is_overdue' => $this->when(isset($this->company_id), fn () => $this->planned_end_date !== null
                && ! $this->resource->isClosed() && $this->planned_end_date->lt(today())),
            'task_stats' => $this->when($this->resource->taskStats !== null, fn () => $this->resource->taskStats),
            'member_stats' => $this->when($this->resource->memberStats !== null, fn () => $this->resource->memberStats),
            'milestone_stats' => $this->when($this->resource->milestoneStats !== null, fn () => $this->resource->milestoneStats),
            'health' => $this->when($this->resource->milestoneStats !== null, fn () => $this->resource->health),
            'budget' => $this->when($this->resource->budgetSummary !== null, fn () => $this->resource->budgetSummary),
            'next_milestone' => $this->when($this->resource->nextMilestone !== null, fn () => $this->resource->nextMilestone),
            'origin_type' => $this->when(isset($this->company_id), $this->origin_type),
            'origin_id' => $this->when(isset($this->company_id), $this->origin_id),
            'archived_at' => $this->when(isset($this->company_id), $this->archived_at),
            'archivedBy' => $this->whenLoaded('archivedBy', fn () => $this->archivedBy ? new CreatedOrUpdatedByResource($this->archivedBy) : null),
            'lock_version' => $this->when(isset($this->lock_version), $this->lock_version),
            'abilities' => $this->when($this->resource->abilities !== null, fn () => $this->resource->abilities),
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? new CreatedOrUpdatedByResource($this->createdBy) : null),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy ? new CreatedOrUpdatedByResource($this->updatedBy) : null),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
