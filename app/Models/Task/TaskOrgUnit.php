<?php

namespace App\Models\Task;

use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskOrgUnit extends Model
{
    public const SOURCE_ASSIGNEE = 'assignee';

    public const SOURCE_MEMBER = 'member';

    /**
     * Fallback for tasks without people: the creator's unit.
     */
    public const SOURCE_CREATOR = 'creator';

    /**
     * Fallback when the creator has no employee record, and the backfilled
     * unit of tasks created before units existed.
     */
    public const SOURCE_MANUAL = 'manual';

    public const PEOPLE_SOURCES = [self::SOURCE_ASSIGNEE, self::SOURCE_MEMBER];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'employee_id' => 'integer',
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'department_id' => 'integer',
            'team_id' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScopes();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withoutGlobalScopes();
    }
}
