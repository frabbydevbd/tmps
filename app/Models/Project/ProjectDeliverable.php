<?php

namespace App\Models\Project;

use App\Models\Employee\Employee;
use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectDeliverable extends Model
{
    use HasFactory, TracksUserActions;

    public const STATUS_PLANNED = 'planned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PLANNED => 'Planned',
        self::STATUS_IN_PROGRESS => 'In progress',
        self::STATUS_SUBMITTED => 'Submitted',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_REJECTED => 'Rejected',
    ];

    /**
     * Allowed moves. Accepting and rejecting are decisions for project
     * managers; reopening an accepted deliverable needs a reason.
     */
    public const TRANSITIONS = [
        self::STATUS_PLANNED => [self::STATUS_IN_PROGRESS, self::STATUS_SUBMITTED],
        self::STATUS_IN_PROGRESS => [self::STATUS_PLANNED, self::STATUS_SUBMITTED],
        self::STATUS_SUBMITTED => [self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_IN_PROGRESS],
        self::STATUS_REJECTED => [self::STATUS_IN_PROGRESS, self::STATUS_SUBMITTED],
        self::STATUS_ACCEPTED => [self::STATUS_IN_PROGRESS],
    ];

    public const DECISIONS = [self::STATUS_ACCEPTED, self::STATUS_REJECTED];

    protected $guarded = ['id'];

    /**
     * What the current user may do, computed for responses only.
     *
     * @var array{manage: bool, statuses: array<int, string>}|null
     */
    public ?array $abilities = null;

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'milestone_id' => 'integer',
            'owner_id' => 'integer',
            'due_date' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'milestone_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    /**
     * Not accepted and past its due date.
     */
    public function isOverdue(): bool
    {
        return ! $this->isAccepted() && $this->due_date !== null && $this->due_date->lt(today());
    }
}
