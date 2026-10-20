<?php

namespace App\Models\TimeTracking;

use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\User;
use App\Traits\TracksUserActions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time an employee spent on a task on one work date. The project is a
 * snapshot of the task's project when the time was logged.
 */
class TimeEntry extends Model
{
    use HasFactory, TracksUserActions;

    /**
     * Most minutes one person may log on a single work date.
     */
    public const MAX_DAILY_MINUTES = 1440;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'task_id' => 'integer',
            'project_id' => 'integer',
            'minutes' => 'integer',
            'is_billable' => 'boolean',
        ];
    }

    /**
     * Stored as a plain date so date ranges compare the same on MySQL and SQLite.
     */
    protected function workDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null,
            set: fn (mixed $value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes(['company', 'branch']);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * People only see and change their own time.
     */
    public function scopeOwnedBy(Builder $query, ?User $user = null): void
    {
        $user ??= auth('api')->user();

        $query->where('time_entries.employee_id', $user?->employee_id ?? 0);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->ownedBy()
            ->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value)
            ->firstOrFail();
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where(fn (Builder $sq) => $sq
                    ->where('time_entries.description', 'like', '%'.$data['search_data'].'%')
                    ->orWhereHas('task', fn (Builder $tq) => $tq
                        ->where('tasks.title', 'like', '%'.$data['search_data'].'%')
                        ->orWhere('tasks.code', 'like', '%'.$data['search_data'].'%')));
            }

            foreach (['task_id', 'project_id'] as $column) {
                if (! empty($data[$column])) {
                    $q->whereIn("time_entries.{$column}", (array) $data[$column]);
                }
            }

            if (isset($data['is_billable']) && $data['is_billable'] !== '') {
                $q->where('time_entries.is_billable', filter_var($data['is_billable'], FILTER_VALIDATE_BOOLEAN));
            }

            if (! empty($data['from'])) {
                $q->where('time_entries.work_date', '>=', $data['from']);
            }

            if (! empty($data['to'])) {
                $q->where('time_entries.work_date', '<=', $data['to']);
            }
        });
    }
}
