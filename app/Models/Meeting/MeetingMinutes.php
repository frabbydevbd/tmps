<?php

namespace App\Models\Meeting;

use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingMinutes extends Model
{
    use TracksUserActions;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_IN_REVIEW => 'In review',
        self::STATUS_APPROVED => 'Approved',
    ];

    protected $table = 'meeting_minutes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'current_version' => 'integer',
            'approved_version' => 'integer',
            'submitted_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MeetingMinuteVersion::class, 'meeting_minutes_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
