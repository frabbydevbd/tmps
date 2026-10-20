<?php

namespace App\Models\Task;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A personal task view: layout, grouping and filters saved under a name.
 */
class TaskSavedView extends Model
{
    use HasFactory;

    public const LAYOUTS = ['list', 'board', 'timeline'];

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
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Views are private: another user's view is reported as missing.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', auth('api')->id())
            ->firstOrFail();
    }
}
