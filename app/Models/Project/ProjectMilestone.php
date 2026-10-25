<?php

namespace App\Models\Project;

use App\Models\Task\Task;
use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectMilestone extends Model
{
    use HasFactory, TracksUserActions;

    protected $guarded = ['id'];

    /**
     * Task figures behind the milestone's progress, computed for responses only.
     *
     * @var array<string, int|null>|null
     */
    public ?array $taskStats = null;

    /**
     * The first target date becomes the baseline; each later move of a set
     * target date counts as a reschedule.
     */
    protected static function booted(): void
    {
        static::creating(function (ProjectMilestone $milestone) {
            $milestone->original_due_date ??= $milestone->due_date;
        });

        static::updating(function (ProjectMilestone $milestone) {
            if (! $milestone->isDirty('due_date')) {
                return;
            }
            if ($milestone->original_due_date === null) {
                $milestone->original_due_date = $milestone->due_date;
            } elseif ($milestone->getOriginal('due_date') !== null && $milestone->due_date !== null) {
                $milestone->reschedule_count++;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'due_date' => 'date',
            'original_due_date' => 'date',
            'reschedule_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'milestone_id');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class, 'milestone_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * An open milestone whose target date has passed.
     */
    public function isOverdue(): bool
    {
        return ! $this->isCompleted() && $this->due_date !== null && $this->due_date->lt(today());
    }
}
