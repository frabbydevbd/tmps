<?php

namespace App\Models\Meeting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A participant's answer after a meeting. Who answered is kept only to allow
 * one answer per person; others see totals and unsigned comments.
 */
class MeetingFeedback extends Model
{
    protected $table = 'meeting_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'employee_id' => 'integer',
            'rating' => 'integer',
            'clear_outcomes' => 'boolean',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
