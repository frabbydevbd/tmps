<?php

namespace App\Models\Meeting;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingSeries extends Model
{
    use TracksUserActions;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    public const END_TYPES = ['never', 'until', 'count'];

    /**
     * Open-ended series are generated this many days ahead.
     */
    public const HORIZON_DAYS = 90;

    /**
     * Hard cap on occurrences in one series, whatever the end condition.
     */
    public const MAX_OCCURRENCES = 200;

    protected $table = 'meeting_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'interval' => 'integer',
            'weekdays' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'max_occurrences' => 'integer',
            'duration_minutes' => 'integer',
            'template' => 'array',
            'generated_until' => 'date',
            'ended_at' => 'datetime',
            'is_request' => 'boolean',
        ];
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'series_id');
    }

    /**
     * @return array{frequency: string, interval: int, weekdays: array<int, int>|null, start_date: string, end_type: string, end_date: ?string, max_occurrences: ?int}
     */
    public function rule(): array
    {
        return [
            'frequency' => $this->frequency,
            'interval' => $this->interval,
            'weekdays' => $this->weekdays,
            'start_date' => $this->start_date->toDateString(),
            'end_type' => $this->end_type,
            'end_date' => $this->end_date?->toDateString(),
            'max_occurrences' => $this->max_occurrences,
        ];
    }
}
