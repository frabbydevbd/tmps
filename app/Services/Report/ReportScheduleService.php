<?php

namespace App\Services\Report;

use App\Exceptions\ApiException;
use App\Mail\ScheduledReportMail;
use App\Models\Report\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reports emailed on a schedule. Each run acts as the schedule's owner, so
 * the email holds only what the owner may see at that moment, and goes only
 * to the owner.
 */
final class ReportScheduleService
{
    public function __construct(private readonly ReportService $reports) {}

    public function getAllReportSchedule(): Collection
    {
        return ReportSchedule::where('user_id', auth('api')->id())->orderBy('name')->get();
    }

    public function storeReportSchedule(array $data): ReportSchedule
    {
        $userId = auth('api')->id();
        if (ReportSchedule::where('user_id', $userId)->count() >= ReportSchedule::MAX_PER_USER) {
            throw new ApiException('You can keep up to '.ReportSchedule::MAX_PER_USER.' scheduled reports. Delete one you no longer need first.', 422);
        }

        $schedule = new ReportSchedule([...$this->attributes($data), 'user_id' => $userId, 'is_active' => true]);
        $schedule->next_run_at = $schedule->nextRunAfter(CarbonImmutable::now());
        $schedule->save();

        return $schedule;
    }

    /**
     * Timing changes and resuming move the next run; pausing clears it.
     */
    public function updateReportSchedule(array $data, ReportSchedule $schedule): ReportSchedule
    {
        $schedule->fill(array_key_exists('name', $data) ? $this->attributes($data) : []);
        if (array_key_exists('is_active', $data)) {
            $schedule->is_active = (bool) $data['is_active'];
        }
        $schedule->next_run_at = $schedule->is_active ? $schedule->nextRunAfter(CarbonImmutable::now()) : null;
        $schedule->save();

        return $schedule;
    }

    public function destroyReportSchedule(ReportSchedule $schedule): void
    {
        $schedule->delete();
    }

    /**
     * Send one schedule now, without changing when it next runs.
     */
    public function sendNow(ReportSchedule $schedule): ReportSchedule
    {
        $this->deliver($schedule, CarbonImmutable::now());

        return $schedule->refresh();
    }

    /**
     * Send every active schedule whose time has come. Each schedule's next run
     * is moved before it is sent, so overlapping runs never send it twice.
     */
    public function sendDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        ReportSchedule::query()->where('is_active', true)->where('next_run_at', '<=', $now)->orderBy('next_run_at')
            ->each(function (ReportSchedule $schedule) use ($now, &$sent) {
                $claimed = ReportSchedule::whereKey($schedule->id)->where('next_run_at', $schedule->next_run_at)
                    ->update(['next_run_at' => $schedule->nextRunAfter($now)]);
                if ($claimed === 1 && $this->deliver($schedule, $now)) {
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * Build the report as the owner and email it. Owners who can no longer see
     * reports have the schedule paused instead.
     */
    private function deliver(ReportSchedule $schedule, CarbonImmutable $now): bool
    {
        $owner = User::find($schedule->user_id);
        $previous = auth('api')->user();

        try {
            if (! $owner || ! $owner->is_active || ! $owner->check('report.access')) {
                $schedule->forceFill([
                    'is_active' => false,
                    'next_run_at' => null,
                    'last_run_at' => $now,
                    'last_status' => ReportSchedule::STATUS_SKIPPED,
                    'last_error' => 'Paused: the owner can no longer see reports.',
                ])->save();

                return false;
            }

            auth('api')->setUser($owner);
            $filters = [...($schedule->filters ?? []), ...$schedule->periodAt($now)];
            $data = $this->reports->{$schedule->report}($filters);
            $csv = $this->reports->toCsv($this->reports->csv($schedule->report, $filters));
            Mail::to($owner->email)->send(new ScheduledReportMail($schedule, $data, $csv));

            $schedule->forceFill(['last_run_at' => $now, 'last_status' => ReportSchedule::STATUS_SENT, 'last_error' => null])->save();

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $schedule->forceFill([
                'last_run_at' => $now,
                'last_status' => ReportSchedule::STATUS_FAILED,
                'last_error' => Str::limit($exception->getMessage(), 480),
            ])->save();

            return false;
        } finally {
            $previous ? auth('api')->setUser($previous) : auth('api')->forgetUser();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'report' => $data['report'],
            'filters' => array_filter($data['filters'] ?? [], fn ($value) => $value !== null && $value !== ''),
            'period' => $data['period'],
            'frequency' => $data['frequency'],
            'weekday' => $data['frequency'] === 'weekly' ? (int) $data['weekday'] : null,
            'month_day' => $data['frequency'] === 'monthly' ? (int) $data['month_day'] : null,
            'send_time' => $data['send_time'],
            'timezone' => $data['timezone'],
        ];
    }
}
