<?php

namespace App\Http\Resources\Meeting;

use App\Http\Resources\CreatedOrUpdatedByResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeetingActivityResource extends JsonResource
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
            'event' => $this->event,
            'changes' => $this->changes,
            'reason' => $this->reason,
            'user' => $this->whenLoaded('user', fn () => $this->user ? new CreatedOrUpdatedByResource($this->user) : null),
            'created_at' => $this->created_at,
        ];
    }
}
