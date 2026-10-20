<?php

namespace App\Models\Project;

use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Task\Task;
use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory, TracksUserActions;

    public const STATUS_PLANNING = 'planning';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PLANNING => 'Planning',
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_ON_HOLD => 'On hold',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const CLOSED_STATUSES = [self::STATUS_COMPLETED, self::STATUS_CANCELLED];

    /**
     * Allowed status moves. Leaving a closed status is a reopen and needs a reason.
     */
    public const TRANSITIONS = [
        self::STATUS_PLANNING => [self::STATUS_ACTIVE, self::STATUS_ON_HOLD, self::STATUS_CANCELLED],
        self::STATUS_ACTIVE => [self::STATUS_ON_HOLD, self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_ON_HOLD => [self::STATUS_ACTIVE, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [self::STATUS_ACTIVE],
        self::STATUS_CANCELLED => [self::STATUS_PLANNING, self::STATUS_ACTIVE],
    ];

    public const ORIGIN_DUPLICATE = 'duplicate';

    public const SORTABLE_COLUMNS = ['id', 'name', 'status', 'planned_start_date', 'planned_end_date', 'updated_at'];

    protected $guarded = ['id'];

    /**
     * What the current user may do with this project, computed for responses only.
     *
     * @var array{manage: bool}|null
     */
    public ?array $abilities = null;

    /**
     * Task figures behind progress, computed for responses only.
     *
     * @var array<string, int>|null
     */
    public ?array $taskStats = null;

    /**
     * Task figures per assignee, computed for the detail response only.
     *
     * @var array<int, array<string, int>>|null
     */
    public ?array $memberStats = null;

    /**
     * Milestone counts behind health, computed for responses only.
     *
     * @var array{total: int, completed: int, overdue: int}|null
     */
    public ?array $milestoneStats = null;

    /**
     * Health with the rules that produced it, computed for responses only.
     *
     * @var array<string, mixed>|null
     */
    public ?array $health = null;

    /**
     * Budget, spending and remaining amount, computed for viewers allowed to see money only.
     *
     * @var array<string, mixed>|null
     */
    public ?array $budgetSummary = null;

    /**
     * The earliest open milestone, computed for the portfolio only.
     *
     * @var array{name: string, due_date: string, is_overdue: bool}|null
     */
    public ?array $nextMilestone = null;

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'department_id' => 'integer',
            'manager_id' => 'integer',
            'planned_start_date' => 'date',
            'planned_end_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
            'archived_at' => 'datetime',
            'lock_version' => 'integer',
            'budget_amount' => 'decimal:2',
        ];
    }

    public static function codeFor(int $id): string
    {
        return 'PRJ-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScopes();
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'project_members')
            ->withoutGlobalScopes(['company', 'branch'])
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class);
    }

    public function costEntries(): HasMany
    {
        return $this->hasMany(ProjectCostEntry::class);
    }

    /**
     * Same as costEntries(); named for the {cost} route parameter.
     */
    public function costs(): HasMany
    {
        return $this->costEntries();
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class);
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    /**
     * Open projects can take new tasks: not archived, completed or cancelled.
     */
    public function acceptsTasks(): bool
    {
        return ! $this->isArchived() && ! $this->isClosed();
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->accessible()
            ->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value)
            ->firstOrFail();
    }

    /**
     * Visible to its creator, manager and members, to superiors of its
     * department, and to all.project.access holders within their company and
     * branch scope. Seeing a project never grants access to its tasks.
     */
    public function scopeAccessible(Builder $query, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        $employeeId = $user->employee_id;
        $departmentIds = $employeeId ? getMyDepartmentIds($employeeId) : [];

        $query->where(function (Builder $q) use ($user, $employeeId, $departmentIds) {
            $q->where('projects.created_by', $user->id);

            if ($employeeId) {
                $q->orWhere('projects.manager_id', $employeeId)
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('project_members')
                        ->whereColumn('project_members.project_id', 'projects.id')
                        ->where('project_members.employee_id', $employeeId));
            }

            if ($departmentIds) {
                $q->orWhereIn('projects.department_id', $departmentIds);
            }

            if ($user->check('all.project.access')) {
                // whereNotNull keeps the group non-empty for users who see every company and branch.
                $q->orWhere(fn (Builder $scoped) => self::withinOrgScope($scoped->whereNotNull('projects.id'), $user));
            }
        });
    }

    /**
     * Managers may edit, change status, archive and restore: the creator, the
     * manager, superiors of its department and all.project.access holders
     * whose organization scope covers it.
     */
    public function isManageableBy(User $user): bool
    {
        $employeeId = $user->employee_id;

        if ($this->created_by === $user->id || ($employeeId && $this->manager_id === $employeeId)) {
            return true;
        }

        if ($employeeId && $this->department_id && in_array($this->department_id, getMyDepartmentIds($employeeId))) {
            return true;
        }

        if (! $user->check('all.project.access')) {
            return false;
        }

        return ($user->check('all.company.access') || in_array($this->company_id, getMyCompanyIds($user->id)))
            && ($user->check('all.branch.access') || $this->branch_id === null || in_array($this->branch_id, getMyBranchIds($user->id)));
    }

    private static function withinOrgScope(Builder $query, User $user): void
    {
        if (! $user->check('all.company.access')) {
            $query->whereIn('projects.company_id', getMyCompanyIds($user->id) ?: [0]);
        }

        if (! $user->check('all.branch.access')) {
            $query->where(fn (Builder $q) => $q->whereNull('projects.branch_id')
                ->orWhereIn('projects.branch_id', getMyBranchIds($user->id) ?: [0]));
        }
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where(fn (Builder $sq) => $sq->where('projects.name', 'like', '%'.$data['search_data'].'%')
                    ->orWhere('projects.code', 'like', '%'.$data['search_data'].'%'));
            }

            foreach (['status', 'manager_id', 'company_id', 'department_id'] as $column) {
                if (! empty($data[$column])) {
                    $q->whereIn("projects.{$column}", (array) $data[$column]);
                }
            }

            $employeeId = auth('api')->user()?->employee_id ?? 0;
            match ($data['involvement'] ?? null) {
                'managing' => $q->where('projects.manager_id', $employeeId),
                'member' => $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->where('project_members.employee_id', $employeeId)),
                default => null,
            };

            // Archived projects stay out of lists unless asked for.
            $archived = $data['archived'] ?? null;
            if ($archived === 'only') {
                $q->whereNotNull('projects.archived_at');
            } elseif ($archived !== 'with') {
                $q->whereNull('projects.archived_at');
            }
        });
    }
}
