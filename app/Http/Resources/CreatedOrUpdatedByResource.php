<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreatedOrUpdatedByResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->code ? $this->id : $this->employee_id,
            'name' => $this->name,
            'email' => $this->when($this->email, $this->email),
            'code' => $this->when($this->code || $this->username, $this->code ?? $this->username),
            'created_at' => $this->when($this->created_at, $this->created_at),
            'image' => $this->when($this->image, asset($this->image))
        ];
    }
}
