<?php

namespace App\Models\TimeTracking;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeTimer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'task_id' => 'integer',
            'is_billable' => 'boolean',
            'running_since' => 'datetime',
            'elapsed_seconds' => 'integer',
            'started_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes(['company', 'branch']);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }

    public function isRunning(): bool
    {
        return $this->running_since !== null;
    }

    /**
     * Seconds counted so far, including the running stretch.
     */
    public function seconds(): int
    {
        return $this->elapsed_seconds + ($this->running_since ? max(0, (int) $this->running_since->diffInSeconds(now())) : 0);
    }
}
