<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\CreatedOrUpdatedByResource;

class TeamResource extends JsonResource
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
            'company_id' => $this->when($this->company_id, $this->company_id),
            'company' => $this->whenLoaded('company', fn() => new CompanyResource($this->company)),
            'branch_id' => $this->when($this->branch_id, $this->branch_id),
            'branch' => $this->whenLoaded('branch', fn() => $this->branch ? new BranchResource($this->branch) : null),
            'department_id' => $this->when($this->department_id, $this->department_id),
            'department' => $this->whenLoaded('department', fn() => $this->department ? new DepartmentResource($this->department) : null),
            'name' => $this->when($this->name, $this->name),
            'code' => $this->when($this->code, $this->code),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'createdBy' => $this->whenLoaded('createdBy', fn() => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn() => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
        ];
    }
}
