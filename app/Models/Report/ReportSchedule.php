<?php

namespace App\Models\Report;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A report emailed to its owner every week or month. The period is relative
 * ("last week") and resolved in the schedule's timezone at each run.
 */
class ReportSchedule extends Model
{
    public const PERIODS = [
        'last_7_days' => 'Last 7 days',
        'last_week' => 'Last week',
        'week_to_date' => 'This week so far',
        'last_30_days' => 'Last 30 days',
        'last_month' => 'Last month',
        'month_to_date' => 'This month so far',
    ];

    public const FREQUENCIES = ['weekly', 'monthly'];

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    /**
     * Most schedules one user may keep.
     */
    public const MAX_PER_USER = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'filters' => 'array',
            'weekday' => 'integer',
            'month_day' => 'integer',
            'is_active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The first send time after the given moment, in UTC.
     */
    public function nextRunAfter(CarbonImmutable $after): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $this->send_time));
        $local = $after->setTimezone($this->timezone);

        if ($this->frequency === 'monthly') {
            $candidate = $local->startOfMonth()->setDay($this->month_day)->setTime($hour, $minute);
            if ($candidate->lte($local)) {
                $candidate = $local->startOfMonth()->addMonthNoOverflow()->setDay($this->month_day)->setTime($hour, $minute);
            }
        } else {
            $candidate = $local->setTime($hour, $minute)->addDays(($this->weekday - $local->dayOfWeek + 7) % 7);
            if ($candidate->lte($local)) {
                $candidate = $candidate->addWeek();
            }
        }

        return $candidate->utc();
    }

    /**
     * The report period for a run at the given moment: {from, to} local dates, inclusive.
     *
     * @return array{from: string, to: string}
     */
    public function periodAt(CarbonImmutable $moment): array
    {
        $today = $moment->setTimezone($this->timezone)->startOfDay();
        $weekStart = $today->subDays(($today->dayOfWeek - ((int) config('workload.week_starts_on')) % 7 + 7) % 7);

        [$from, $to] = match ($this->period) {
            'last_7_days' => [$today->subDays(7), $today->subDay()],
            'last_week' => [$weekStart->subWeek(), $weekStart->subDay()],
            'week_to_date' => [$weekStart, $today],
            'last_30_days' => [$today->subDays(30), $today->subDay()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()->subDay()],
            default => [$today->startOfMonth(), $today],
        };

        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    /**
     * Only the owner sees or changes a schedule; others get a 404.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', auth('api')->id())
            ->firstOrFail();
    }
}
