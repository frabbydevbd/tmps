<?php

namespace App\Http\Resources\Meeting;

use App\Models\Meeting\MeetingDecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeetingDecisionResource extends JsonResource
{
    /**
     * A decision with its meeting, for the decision log. A linked task the
     * viewer cannot open shows its code only.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'statement' => $this->statement,
            'rationale' => $this->rationale,
            'decided_on' => $this->decided_on?->toDateString(),
            'status' => ['value' => $this->status, 'label' => MeetingDecision::STATUSES[$this->status] ?? $this->status],
            'owner' => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
            'meeting' => $this->whenLoaded('meeting', fn () => [
                'id' => $this->meeting->id,
                'code' => $this->meeting->code,
                'title' => $this->meeting->title,
                'starts_at' => $this->meeting->starts_at->toIso8601String(),
                'project' => $this->meeting->project ? ['id' => $this->meeting->project->id, 'code' => $this->meeting->project->code, 'name' => $this->meeting->project->name] : null,
            ]),
            'task' => $this->task ? [
                'code' => $this->task->code,
                ...($this->task_visible ? [
                    'id' => $this->task->id,
                    'title' => $this->task->title,
                    'status' => $this->task->status ? ['name' => $this->task->status->name, 'color' => $this->task->status->color, 'category' => $this->task->status->category] : null,
                ] : []),
            ] : null,
        ];
    }
}
