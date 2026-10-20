<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingPreparationItem extends Model
{
    use TracksUserActions;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'owner_id' => 'integer',
            'is_required' => 'boolean',
            'is_done' => 'boolean',
            'done_at' => 'datetime',
            'position' => 'integer',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
