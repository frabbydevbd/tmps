<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingActionItem extends Model
{
    use TracksUserActions;

    protected $guarded = ['id'];

    /**
     * Whether the current user may open the converted task, computed for responses only.
     */
    public ?bool $taskIsVisible = null;

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'assignee_id' => 'integer',
            'task_id' => 'integer',
            'due_date' => 'date',
            'converted_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assignee_id')->withoutGlobalScopes(['company', 'branch']);
    }

    /**
     * The task it became. Loaded without access scopes; callers decide what of it to show.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }

    public function isConverted(): bool
    {
        return $this->task_id !== null;
    }
}
