<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingRisk extends Model
{
    use TracksUserActions;

    public const KINDS = [
        'risk' => 'Risk',
        'issue' => 'Issue',
        'blocker' => 'Blocker',
        'question' => 'Open question',
    ];

    public const SEVERITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];

    public const STATUSES = ['open' => 'Open', 'mitigating' => 'Being handled', 'resolved' => 'Resolved'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'agenda_item_id' => 'integer',
            'owner_id' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function agendaItem(): BelongsTo
    {
        return $this->belongsTo(MeetingAgendaItem::class, 'agenda_item_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_id')->withoutGlobalScopes(['company', 'branch']);
    }
}
