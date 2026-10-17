<?php

namespace App\Models\Task;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskRecurrence extends Model
{
    use TracksUserActions;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    public const END_TYPES = ['never', 'until', 'count'];

    /**
     * schedule: occurrences appear on their date (minus lead days) whether or
     * not the previous one is finished. completion: the next occurrence is
     * created only when the latest one is done or cancelled.
     */
    public const GENERATE_WHEN = ['schedule', 'completion'];

    /**
     * Safety limit for occurrences created for one series in one run.
     */
    public const MAX_PER_RUN = 50;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_task_id' => 'integer',
            'interval' => 'integer',
            'weekdays' => 'array',
            'month_day' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'max_occurrences' => 'integer',
            'lead_days' => 'integer',
            'due_offset_days' => 'integer',
            'last_occurrence_date' => 'immutable_date',
            'next_occurrence_date' => 'immutable_date',
            'occurrences_count' => 'integer',
            'is_active' => 'boolean',
            'stopped_at' => 'datetime',
        ];
    }

    public function sourceTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'source_task_id')->withoutGlobalScopes();
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(Task::class, 'recurrence_id')->withoutGlobalScopes();
    }

    /**
     * Human readable rule, e.g. "Every 2 weeks on Mon, Wed".
     */
    public function summary(): string
    {
        $unit = ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'yearly' => 'year'][$this->frequency];
        $text = $this->interval === 1 ? 'Every '.$unit : "Every {$this->interval} {$unit}s";

        if ($this->frequency === 'weekly' && $this->weekdays) {
            $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
            $text .= ' on '.collect($this->weekdays)->sort()->map(fn (int $day) => $names[$day])->implode(', ');
        }

        if ($this->frequency === 'monthly') {
            $text .= ' on day '.$this->month_day;
        }

        if ($this->frequency === 'yearly') {
            $text .= ' on '.$this->start_date->format('j M');
        }

        return match ($this->end_type) {
            'until' => $text.', until '.$this->end_date->format('j M Y'),
            'count' => $text.", {$this->max_occurrences} times",
            default => $text,
        };
    }
}
