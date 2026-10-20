<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array. Task details are left out when
     * the user can no longer open the task.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data;
        $accessible = (bool) ($this->is_accessible ?? true);

        return [
            'id' => $this->id,
            'kind' => $data['kind'] ?? null,
            'is_accessible' => $accessible,
            'task' => isset($data['task']) ? ($accessible ? $data['task'] : ['id' => null, 'code' => null, 'title' => null]) : null,
            'actor' => $data['actor'] ?? null,
            'details' => $accessible ? ($data['details'] ?? []) : [],
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
