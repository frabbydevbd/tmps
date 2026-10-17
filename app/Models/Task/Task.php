<?php

namespace App\Models\Task;

use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\User;
use App\Traits\CompanyBranchAccessScope;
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
    use CompanyBranchAccessScope, HasFactory, TracksUserActions;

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

    public const SORTABLE_COLUMNS = ['code', 'title', 'priority', 'start_date', 'due_date', 'created_at', 'updated_at'];

    protected $guarded = ['id'];

    /**
     * What the current user may do with this task, computed for responses only
     * and never persisted.
     *
     * @var array{manage: bool, transition: bool, following: bool}|null
     */
    public ?array $abilities = null;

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

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'company_id' => 'integer',
            'parent_id' => 'integer',
            'created_by' => 'integer',
            'assignee_id' => 'integer',
            'department_id' => 'integer',
            'team_id' => 'integer',
            'estimate_minutes' => 'integer',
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

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class);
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
     * Tasks the user may see: everything in their company/branch scope with
     * all.task.access, otherwise tasks they created, are assigned to, support or
     * follow, plus tasks of departments and teams they supervise.
     */
    public function scopeAccessible(Builder $query, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        if ($user->check('all.task.access')) {
            return;
        }

        $employeeId = $user->employee_id;
        $departmentIds = $employeeId ? getMyDepartmentIds($employeeId) : [];
        $teamIds = $employeeId ? getMyTeamIds($employeeId) : [];

        $query->where(function (Builder $q) use ($user, $employeeId, $departmentIds, $teamIds) {
            $q->where('tasks.created_by', $user->id);

            if ($employeeId) {
                $q->orWhere('tasks.assignee_id', $employeeId)
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('task_members')
                        ->whereColumn('task_members.task_id', 'tasks.id')
                        ->where('task_members.employee_id', $employeeId))
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('task_followers')
                        ->whereColumn('task_followers.task_id', 'tasks.id')
                        ->where('task_followers.employee_id', $employeeId));
            }

            if ($departmentIds) {
                $q->orWhereIn('tasks.department_id', $departmentIds);
            }

            if ($teamIds) {
                $q->orWhereIn('tasks.team_id', $teamIds);
            }
        });
    }

    /**
     * Managers may edit, assign, archive and restore: all.task.access holders,
     * the creator, the primary assignee, and department/team superiors.
     */
    public function isManageableBy(User $user): bool
    {
        if ($user->check('all.task.access') || $this->created_by === $user->id) {
            return true;
        }

        $employeeId = $user->employee_id;
        if (! $employeeId) {
            return false;
        }

        return $this->assignee_id === $employeeId
            || ($this->department_id && in_array($this->department_id, getMyDepartmentIds($employeeId)))
            || ($this->team_id && in_array($this->team_id, getMyTeamIds($employeeId)));
    }

    /**
     * Supporting members may also move a task through its workflow.
     */
    public function isTransitionableBy(User $user): bool
    {
        return $this->isManageableBy($user)
            || ($user->employee_id && $this->members()->whereKey($user->employee_id)->exists());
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

            foreach (['company_id', 'branch_id', 'department_id', 'team_id', 'task_status_id', 'priority', 'assignee_id', 'parent_id'] as $column) {
                if (! empty($data[$column])) {
                    $q->whereIn("tasks.{$column}", (array) $data[$column]);
                }
            }

            $user = auth('api')->user();
            $employeeId = $user?->employee_id ?? 0;
            match ($data['involvement'] ?? null) {
                'assigned' => $q->where('tasks.assignee_id', $employeeId),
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
