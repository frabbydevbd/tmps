<?php

namespace App\Models\Task;

use App\Models\Employee\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task view saved under a name: layout, grouping, filters and table
 * columns. Private to its owner unless shared with the owner's team,
 * department or company; others may apply a shared view but not change it.
 */
class TaskSavedView extends Model
{
    use HasFactory;

    public const LAYOUTS = ['list', 'table', 'board', 'timeline', 'calendar'];

    /**
     * Columns the table layout can show, in their default order.
     */
    public const TABLE_COLUMNS = [
        'status', 'priority', 'assignee', 'reviewer', 'project', 'milestone', 'tags', 'department',
        'start_date', 'due_date', 'estimate', 'logged', 'story_points', 'progress', 'created_at', 'updated_at', 'completed_at',
    ];

    public const AUDIENCE_TEAM = 'team';

    public const AUDIENCE_DEPARTMENT = 'department';

    public const AUDIENCE_COMPANY = 'company';

    public const AUDIENCES = [self::AUDIENCE_TEAM, self::AUDIENCE_DEPARTMENT, self::AUDIENCE_COMPANY];

    /**
     * Most views one user may save.
     */
    public const MAX_PER_USER = 30;

    /**
     * Task list filters a view may store.
     */
    public const FILTER_KEYS = [
        'search_data', 'involvement', 'task_status_id', 'priority', 'tag', 'project_id', 'milestone_id', 'company_id', 'branch_id',
        'department_id', 'team_id', 'unassigned', 'blocked', 'overdue', 'archived', 'sort_by', 'sort_direction',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'filters' => 'array',
            'columns' => 'array',
            'audience_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user's own views and views shared with their team, department or company.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $employee = $user->employee_id
            ? Employee::withoutGlobalScopes()->whereKey($user->employee_id)->first(['id', 'company_id', 'department_id', 'team_id'])
            : null;

        $query->where(function (Builder $q) use ($user, $employee) {
            $q->where('user_id', $user->id);
            if (! $employee) {
                return;
            }
            foreach ([self::AUDIENCE_TEAM => $employee->team_id, self::AUDIENCE_DEPARTMENT => $employee->department_id, self::AUDIENCE_COMPANY => $employee->company_id] as $audience => $id) {
                if ($id) {
                    $q->orWhere(fn (Builder $shared) => $shared->where('audience', $audience)->where('audience_id', $id));
                }
            }
        });
    }

    public function isShared(): bool
    {
        return $this->audience !== null;
    }

    /**
     * Only the owner changes a view: another user's view is reported as missing.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', auth('api')->id())
            ->firstOrFail();
    }
}
