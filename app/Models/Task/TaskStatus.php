<?php

namespace App\Models\Task;

use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskStatus extends Model
{
    use HasActiveScope, HasFactory, TracksUserActions;

    public const CATEGORY_TODO = 'todo';

    public const CATEGORY_IN_PROGRESS = 'in_progress';

    public const CATEGORY_REVIEW = 'review';

    public const CATEGORY_DONE = 'done';

    public const CATEGORY_CANCELLED = 'cancelled';

    public const CATEGORIES = [
        self::CATEGORY_TODO => 'To Do',
        self::CATEGORY_IN_PROGRESS => 'In Progress',
        self::CATEGORY_REVIEW => 'Review',
        self::CATEGORY_DONE => 'Done',
        self::CATEGORY_CANCELLED => 'Cancelled',
    ];

    /**
     * Categories that end a task's active lifecycle.
     */
    public const CLOSED_CATEGORIES = [self::CATEGORY_DONE, self::CATEGORY_CANCELLED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function nextStatuses(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_status_transitions', 'from_status_id', 'to_status_id')
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function isClosed(): bool
    {
        return in_array($this->category, self::CLOSED_CATEGORIES, true);
    }

    /**
     * A status without configured transitions may move to any active status.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($target->id === $this->id || ! $target->is_active) {
            return false;
        }

        $configured = $this->relationLoaded('nextStatuses')
            ? $this->nextStatuses->pluck('id')
            : $this->nextStatuses()->pluck('task_statuses.id');

        return $configured->isEmpty() || $configured->contains($target->id);
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function ($q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where('name', 'like', '%'.$data['search_data'].'%');
            }
            if (! empty($data['is_active'])) {
                $q->where('is_active', $data['is_active'] == 1);
            }
            if (! empty($data['category'])) {
                $q->where('category', $data['category']);
            }
        });
    }
}
