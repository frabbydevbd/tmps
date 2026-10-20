<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingAgendaItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'position' => 'integer',
            'owner_id' => 'integer',
            'duration_minutes' => 'integer',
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
}
