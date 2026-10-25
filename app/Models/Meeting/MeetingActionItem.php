<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingActionItem extends Model
{
    use TracksUserActions;

    protected $guarded = ['id'];

    /**
     * Whether the current user may open the converted task, computed for responses only.
     */
    public ?bool $taskIsVisible = null;

    protected function casts(): array
    {
        return [
            'meeting_id' => 'integer',
            'assignee_id' => 'integer',
            'task_id' => 'integer',
            'due_date' => 'date',
            'deferral_count' => 'integer',
            'converted_at' => 'datetime',
            'carried_from_id' => 'integer',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assignee_id')->withoutGlobalScopes(['company', 'branch']);
    }

    /**
     * The task it became. Loaded without access scopes; callers decide what of it to show.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }

    /**
     * The earlier occurrence's item this one continues.
     */
    public function carriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_from_id');
    }

    /**
     * Copies of this item in later occurrences.
     */
    public function carriedTo(): HasMany
    {
        return $this->hasMany(self::class, 'carried_from_id');
    }

    public function deferrals(): HasMany
    {
        return $this->hasMany(MeetingActionItemDeferral::class, 'action_item_id')->orderBy('id');
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(MeetingActionEscalation::class, 'action_item_id')->orderBy('id');
    }

    /**
     * The date the work is due now: the task's once converted, else the item's own.
     */
    public function effectiveDueDate(): ?string
    {
        return ($this->task?->due_date ?? $this->due_date)?->toDateString();
    }

    public function isConverted(): bool
    {
        return $this->task_id !== null;
    }
}
