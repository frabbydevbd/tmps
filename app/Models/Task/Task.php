<?php

namespace App\Models\Task;

use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Task extends Model
{
    use HasFactory, TracksUserActions;

    public const PRIORITY_LOW = 1;

    public const PRIORITY_MEDIUM = 2;

    public const PRIORITY_HIGH = 3;

    public const PRIORITY_URGENT = 4;

    public const PRIORITIES = [
        self::PRIORITY_LOW => 'Low',
        self::PRIORITY_MEDIUM => 'Medium',
        self::PRIORITY_HIGH => 'High',
        self::PRIORITY_URGENT => 'Urgent',
    ];

    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_DUPLICATE = 'duplicate';

    public const ORIGIN_RECURRENCE = 'recurrence';

    /**
     * Maximum depth of nested subtasks, counting the root task as level one.
     */
    public const MAX_DEPTH = 5;

    public const MAX_STORY_POINTS = 100;

    public const SORTABLE_COLUMNS = ['code', 'title', 'priority', 'story_points', 'estimate_minutes', 'start_date', 'due_date', 'completed_at', 'created_at', 'updated_at'];

    /**
     * List groupings and the column each one groups by.
     */
    public const GROUPABLE_COLUMNS = [
        'status' => 'task_status_id',
        'priority' => 'priority',
        'assignee' => 'assignee_id',
        'project' => 'project_id',
    ];

    /**
     * Most tasks one timeline request returns.
     */
    public const TIMELINE_LIMIT = 500;

    protected $guarded = ['id'];

    /**
     * What the current user may do with this task, computed for responses only
     * and never persisted.
     *
     * @var array{manage: bool, transition: bool, review: bool, following: bool}|null
     */
    public ?array $abilities = null;

    /**
     * The most recent review outcome, computed for responses only.
     */
    public ?TaskActivity $latestReview = null;

    /**
     * Statuses the task may move to next, computed for responses only.
     *
     * @var Collection<int, TaskStatus>|null
     */
    public ?Collection $allowedStatusOptions = null;

    /**
     * People left out when this task was created as a duplicate.
     */
    public ?int $skippedPeople = null;

    /**
     * Recent occurrences of this task's series that the user can see.
     *
     * @var Collection<int, Task>|null
     */
    public ?Collection $seriesOccurrences = null;

    /**
     * Custom fields that apply to this task, with their values, computed for
     * the detail response only.
     *
     * @var Collection<int, array<string, mixed>>|null
     */
    public ?Collection $customFieldValues = null;

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'company_id' => 'integer',
            'parent_id' => 'integer',
            'created_by' => 'integer',
            'assignee_id' => 'integer',
            'reviewer_id' => 'integer',
            'project_id' => 'integer',
            'milestone_id' => 'integer',
            'department_id' => 'integer',
            'team_id' => 'integer',
            'estimate_minutes' => 'integer',
            'story_points' => 'integer',
            'lock_version' => 'integer',
            'start_date' => 'date',
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'recurrence_id' => 'integer',
            'occurrence_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScope('company');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScopes(['company', 'branch']);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withoutGlobalScopes(['company', 'branch']);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'task_status_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assignee_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'milestone_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'task_members')
            ->withoutGlobalScopes(['company', 'branch'])
            ->withPivot('created_by')
            ->withTimestamps();
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'task_followers')
            ->withoutGlobalScopes(['company', 'branch'])
            ->withPivot('created_by')
            ->withTimestamps();
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('display_order')->orderBy('id');
    }

    /**
     * Tasks that must finish before this one.
     */
    public function blockedBy(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'task_id', 'depends_on_id')
            ->withPivot('created_by')
            ->withTimestamps();
    }

    /**
     * Tasks waiting for this one.
     */
    public function blocking(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'depends_on_id', 'task_id')
            ->withPivot('created_by')
            ->withTimestamps();
    }

    /**
     * Limit a task query to unfinished work: not archived and not done/cancelled.
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('archived_at'))
            ->whereHas('status', fn (Builder $q) => $q->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES));
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(TaskTag::class, 'task_tag')
            ->withoutGlobalScope('company')
            ->orderBy('name');
    }

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(TaskRecurrence::class, 'recurrence_id');
    }

    public function orgUnits(): HasMany
    {
        return $this->hasMany(TaskOrgUnit::class);
    }

    /**
     * Time logged against this task by anyone.
     */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->accessible()
            ->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value)
            ->firstOrFail();
    }

    /**
     * Progress = completed units / eligible units, where units are direct
     * subtasks (excluding archived and cancelled ones; done ones count as
     * completed) plus checklist items. A done task is always 100%. Returns
     * null unless the counts from TaskService::progressCounts() are loaded.
     *
     * @return array{percent: int, completed: int, total: int}|null
     */
    public function progress(): ?array
    {
        if (! isset($this->eligible_subtasks_count, $this->checklist_items_count)) {
            return null;
        }

        $total = $this->eligible_subtasks_count + $this->checklist_items_count;
        $completed = ($this->done_subtasks_count ?? 0) + ($this->completed_checklist_items_count ?? 0);

        if ($this->status?->category === TaskStatus::CATEGORY_DONE) {
            return ['percent' => 100, 'completed' => $total, 'total' => $total];
        }

        return [
            'percent' => $total ? (int) floor($completed * 100 / $total) : 0,
            'completed' => $completed,
            'total' => $total,
        ];
    }

    public static function codeFor(int $id): string
    {
        return 'TSK-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && $this->due_date->lt(today())
            && ! $this->status?->isClosed();
    }

    /**
     * Tasks the user may see:
     * - tasks they created, are assigned to, support or follow (in any company);
     * - tasks with an organization unit in a department or team they supervise;
     * - with all.task.access, tasks with an organization unit inside their
     *   company/branch scope.
     */
    public function scopeAccessible(Builder $query, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        $employeeId = $user->employee_id;
        $departmentIds = $employeeId ? getMyDepartmentIds($employeeId) : [];
        $teamIds = $employeeId ? getMyTeamIds($employeeId) : [];

        $query->where(function (Builder $q) use ($user, $employeeId, $departmentIds, $teamIds) {
            $q->where('tasks.created_by', $user->id);

            if ($employeeId) {
                $q->orWhere('tasks.assignee_id', $employeeId)
                    ->orWhere('tasks.reviewer_id', $employeeId)
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('task_members')
                        ->whereColumn('task_members.task_id', 'tasks.id')
                        ->where('task_members.employee_id', $employeeId))
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('task_followers')
                        ->whereColumn('task_followers.task_id', 'tasks.id')
                        ->where('task_followers.employee_id', $employeeId));
            }

            if ($departmentIds || $teamIds) {
                $q->orWhereExists(fn ($sub) => self::unitsOfTask($sub)->where(function ($units) use ($departmentIds, $teamIds) {
                    $units->whereIn('task_org_units.department_id', $departmentIds ?: [0])
                        ->orWhereIn('task_org_units.team_id', $teamIds ?: [0]);
                }));
            }

            if ($user->check('all.task.access')) {
                $q->orWhereExists(fn ($sub) => self::withinOrgScope(self::unitsOfTask($sub), $user));
            }
        });
    }

    /**
     * Managers may edit, assign, archive and restore: the creator, the primary
     * assignee, supervisors of one of the task's departments or teams, and
     * all.task.access holders whose organization scope covers the task.
     */
    public function isManageableBy(User $user): bool
    {
        if ($this->created_by === $user->id) {
            return true;
        }

        $employeeId = $user->employee_id;
        if ($employeeId && $this->assignee_id === $employeeId) {
            return true;
        }

        // Uses the loaded units when a list already eager-loaded them.
        $units = $this->relationLoaded('orgUnits') ? $this->orgUnits : $this->orgUnits()->get();

        if ($employeeId) {
            $departmentIds = getMyDepartmentIds($employeeId);
            $teamIds = getMyTeamIds($employeeId);
            $supervises = $units->contains(fn (TaskOrgUnit $unit) => in_array($unit->department_id, $departmentIds)
                || in_array($unit->team_id, $teamIds));
            if ($supervises) {
                return true;
            }
        }

        if (! $user->check('all.task.access')) {
            return false;
        }

        $allCompanies = $user->check('all.company.access');
        $allBranches = $user->check('all.branch.access');
        $companyIds = $allCompanies ? [] : getMyCompanyIds($user->id);
        $branchIds = $allBranches ? [] : getMyBranchIds($user->id);

        return $units->contains(fn (TaskOrgUnit $unit) => ($allCompanies || in_array($unit->company_id, $companyIds))
            && ($allBranches || $unit->branch_id === null || in_array($unit->branch_id, $branchIds)));
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private static function unitsOfTask($query)
    {
        return $query->selectRaw('1')->from('task_org_units')->whereColumn('task_org_units.task_id', 'tasks.id');
    }

    /**
     * Limit task_org_units rows to the user's company and branch scope.
     *
     * @param  \Illuminate\Database\Query\Builder  $units
     */
    public static function withinOrgScope($units, User $user)
    {
        if (! $user->check('all.company.access')) {
            $units->whereIn('task_org_units.company_id', getMyCompanyIds($user->id) ?: [0]);
        }

        if (! $user->check('all.branch.access')) {
            $units->where(fn ($q) => $q->whereNull('task_org_units.branch_id')
                ->orWhereIn('task_org_units.branch_id', getMyBranchIds($user->id) ?: [0]));
        }

        return $units;
    }

    /**
     * Supporting members may also move a task through its workflow.
     */
    public function isTransitionableBy(User $user): bool
    {
        return $this->isManageableBy($user)
            || ($user->employee_id && $this->members()->whereKey($user->employee_id)->exists());
    }

    /**
     * Only the named reviewer approves or sends back a task waiting for review.
     */
    public function isReviewableBy(User $user): bool
    {
        return $this->reviewer_id !== null
            && $user->employee_id === $this->reviewer_id
            && ! $this->isArchived()
            && $this->status?->category === TaskStatus::CATEGORY_REVIEW;
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where(function (Builder $sq) use ($data) {
                    $sq->where('tasks.title', 'like', '%'.$data['search_data'].'%')
                        ->orWhere('tasks.code', 'like', '%'.$data['search_data'].'%');
                });
            }

            foreach (['task_status_id', 'priority', 'assignee_id', 'parent_id', 'project_id', 'milestone_id'] as $column) {
                if (! empty($data[$column])) {
                    $q->whereIn("tasks.{$column}", (array) $data[$column]);
                }
            }

            // A task matches an organization filter when any of its units does.
            foreach (['company_id', 'branch_id', 'department_id', 'team_id'] as $column) {
                if (! empty($data[$column])) {
                    $q->whereExists(fn ($sub) => self::unitsOfTask($sub)->whereIn("task_org_units.{$column}", (array) $data[$column]));
                }
            }

            $user = auth('api')->user();
            $employeeId = $user?->employee_id ?? 0;
            match ($data['involvement'] ?? null) {
                'assigned' => $q->where('tasks.assignee_id', $employeeId),
                'reviewing' => $q->where('tasks.reviewer_id', $employeeId),
                'created' => $q->where('tasks.created_by', $user?->id ?? 0),
                'supporting' => $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('task_members')
                    ->whereColumn('task_members.task_id', 'tasks.id')
                    ->where('task_members.employee_id', $employeeId)),
                'following' => $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('task_followers')
                    ->whereColumn('task_followers.task_id', 'tasks.id')
                    ->where('task_followers.employee_id', $employeeId)),
                default => null,
            };

            if (! empty($data['created_by'])) {
                $q->where('tasks.created_by', $data['created_by']);
            }

            if (! empty($data['tag'])) {
                $tags = array_map(fn ($tag) => TaskTag::normalizeName((string) $tag), (array) $data['tag']);
                $q->whereHas('tags', fn (Builder $sq) => $sq->whereIn('task_tags.name', $tags));
            }

            if (! empty($data['blocked'])) {
                $q->whereHas('blockedBy', fn (Builder $sq) => $sq->withoutGlobalScopes()->open());
            }

            if (! empty($data['unassigned'])) {
                $q->whereNull('tasks.assignee_id');
            }

            // Tree view: top-level tasks plus subtasks whose parent the user
            // cannot see, so that no visible task is hidden under a parent.
            if (! empty($data['tree_roots']) && ($viewer = auth('api')->user())) {
                $q->where(fn (Builder $sq) => $sq->whereNull('tasks.parent_id')
                    ->orWhereNotIn('tasks.parent_id', self::query()->accessible($viewer)->select('tasks.id')));
            }

            if (! empty($data['root_only'])) {
                $q->whereNull('tasks.parent_id');
            }

            if (! empty($data['category'])) {
                $q->whereHas('status', fn (Builder $sq) => $sq->whereIn('category', (array) $data['category']));
            }

            if (! empty($data['due_from'])) {
                $q->whereDate('tasks.due_date', '>=', $data['due_from']);
            }

            if (! empty($data['due_to'])) {
                $q->whereDate('tasks.due_date', '<=', $data['due_to']);
            }

            if (! empty($data['completed_from'])) {
                $q->whereDate('tasks.completed_at', '>=', $data['completed_from']);
            }

            if (! empty($data['overdue'])) {
                $q->whereDate('tasks.due_date', '<', today())
                    ->whereHas('status', fn (Builder $sq) => $sq->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES));
            }

            $archived = $data['archived'] ?? null;
            if ($archived === 'only') {
                $q->whereNotNull('tasks.archived_at');
            } elseif ($archived !== 'with') {
                $q->whereNull('tasks.archived_at');
            }
        });
    }
}
