<?php

namespace App\Http\Resources\Employee\Employee;

use App\Http\Resources\Authorization\RoleManageResource;
use App\Http\Resources\Configaration\GenderResource;
use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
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
            'code' => $this->when($this->code, $this->code),
            'first_name' => $this->when($this->first_name, $this->first_name),
            'last_name' => $this->when($this->last_name, $this->last_name),
            'name' => $this->when($this->name, $this->name),
            'email' => $this->when($this->email, $this->email),
            'country_code' => $this->when($this->country_code, $this->country_code),
            'number' => $this->when($this->number, $this->number),
            'image' => $this->when($this->image, asset($this->image ?? 'default.jpg')),
            'gender_id' => $this->when($this->gender_id, $this->gender_id),
            'gender' => $this->whenLoaded('gender', fn () => $this->gender ? new GenderResource($this->gender) : null),
            'date_of_birth' => $this->when($this->date_of_birth, fn () => $this->date_of_birth?->toDateString()),
            'joining_at' => $this->when($this->joining_at, fn () => $this->joining_at?->toDateString()),
            'is_active' => $this->when(isset($this->is_active), $this->is_active),
            'is_auth' => $this->when(isset($this->is_auth), $this->is_auth),
            'role_id' => $this->when($this->role_id, $this->role_id),
            'role' => $this->whenLoaded('role', fn () => new RoleManageResource($this->role)),
            'createdBy' => $this->whenLoaded('createdBy', fn () => new CreatedOrUpdatedByResource($this->createdBy)),
            'updatedBy' => $this->whenLoaded('updatedBy', fn () => new CreatedOrUpdatedByResource($this->updatedBy)),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'updated_at' => $this->when($this->updated_at, $this->updated_at),
            'token' => $this->when($this->resource->hasAppended('access_token'), fn () => $this->access_token),
        ];
    }
}
