<?php

namespace App\Models\Workload;

use App\Models\Employee\Employee;
use App\Traits\TracksUserActions;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much an employee can work from a date on: minutes per working day and
 * which weekdays are working days. A new record starts a new period, so the
 * history shows what capacity applied at any time.
 */
class EmployeeCapacity extends Model
{
    use HasFactory, TracksUserActions;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'daily_minutes' => 'integer',
            'working_days' => 'array',
        ];
    }

    /**
     * Stored as a plain date so the per-employee unique date compares the same
     * on MySQL and SQLite.
     */
    protected function effectiveFrom(): Attribute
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

    public function isWorkingDay(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->working_days ?? [], true);
    }

    public function weeklyMinutes(): int
    {
        return $this->daily_minutes * count($this->working_days ?? []);
    }

    /**
     * The organization default, for employees without a record. Not persisted.
     */
    public static function fallback(int $employeeId): self
    {
        $capacity = new self([
            'employee_id' => $employeeId,
            'daily_minutes' => (int) config('workload.default_daily_minutes'),
            'working_days' => config('workload.default_working_days'),
        ]);
        $capacity->effective_from = null;

        return $capacity;
    }
}
