<?php

namespace App\Models\Task;

use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskChecklistItem extends Model
{
    use TracksUserActions;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
            'display_order' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
