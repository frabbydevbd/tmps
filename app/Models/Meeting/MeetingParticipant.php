<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingParticipant extends Model
{
    public const RSVP_INVITED = 'invited';

    public const RSVPS = ['invited', 'accepted', 'tentative', 'declined'];

    public const ATTENDANCE = ['attended', 'apologies', 'no_show'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'employee_id' => 'integer',
            'is_required' => 'boolean',
            'responded_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes(['company', 'branch']);
    }
}
