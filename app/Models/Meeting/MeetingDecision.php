<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingDecision extends Model
{
    use TracksUserActions;

    public const STATUSES = [
        'agreed' => 'Agreed',
        'in_progress' => 'Being carried out',
        'implemented' => 'Implemented',
        'reversed' => 'Reversed',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'agenda_item_id' => 'integer',
            'owner_id' => 'integer',
            'task_id' => 'integer',
            'decided_on' => 'date',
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

    /**
     * Loaded without access scopes; callers decide what of it to show.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        if (! empty($data['search_data'])) {
            $query->where(fn (Builder $q) => $q->where('meeting_decisions.statement', 'like', '%'.$data['search_data'].'%')
                ->orWhere('meeting_decisions.rationale', 'like', '%'.$data['search_data'].'%'));
        }
        foreach (['status', 'owner_id'] as $column) {
            if (! empty($data[$column])) {
                $query->whereIn("meeting_decisions.{$column}", (array) $data[$column]);
            }
        }
        if (! empty($data['project_id'])) {
            $query->whereHas('meeting', fn (Builder $q) => $q->where('project_id', $data['project_id']));
        }
        if (! empty($data['from'])) {
            $query->whereDate('meeting_decisions.decided_on', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('meeting_decisions.decided_on', '<=', $data['to']);
        }
    }
}
