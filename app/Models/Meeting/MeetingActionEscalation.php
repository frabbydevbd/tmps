<?php

namespace App\Models\Meeting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One escalation level sent for an overdue action item and its due date.
 */
class MeetingActionEscalation extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'action_item_id' => 'integer',
            'level' => 'integer',
            'due_date' => 'date',
            'days_overdue' => 'integer',
            'recipient_ids' => 'array',
        ];
    }

    public function actionItem(): BelongsTo
    {
        return $this->belongsTo(MeetingActionItem::class, 'action_item_id');
    }
}
