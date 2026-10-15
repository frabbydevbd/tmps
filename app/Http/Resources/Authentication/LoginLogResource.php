<?php

namespace App\Http\Resources\Authentication;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoginLogResource extends JsonResource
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
            'device' => $this->device,
            'platform' => $this->platform,
            'browser' => $this->browser,
            'ip_address' => $this->ip_address,
            'login_at' => $this->login_at,
            'logged_out_at' => $this->logged_out_at,
            'is_active' => is_null($this->logged_out_at),
            'is_current_device' => (bool) ($this->is_current_device ?? false),
        ];
    }
}
