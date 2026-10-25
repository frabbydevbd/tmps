<?php

namespace App\Services\TimeTracking;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use App\Models\TimeTracking\TimeTimer;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One timer per person, kept on the server so a closed browser loses
 * nothing. Starting the same task again returns the running timer; stopping
 * turns it into a time entry under the usual rules (daily limit, locked
 * periods, task history).
 */
final class TimerService
{
    public function __construct(private readonly TimeEntryService $entries) {}

    public function current(): ?TimeTimer
    {
        return TimeTimer::with('task:id,code,title,project_id')->where('employee_id', $this->employeeId())->first();
    }

    /**
     * @param  array{task_id: int, description?: ?string, is_billable?: bool}  $data
     */
    public function start(array $data): TimeTimer
    {
        $employeeId = $this->employeeId();
        $task = Task::query()->accessible()->whereKey($data['task_id'])->first();
        if (! $task) {
            throw ValidationException::withMessages(['task_id' => 'You cannot log time on this task.']);
        }
        if ($task->isArchived()) {
            throw ValidationException::withMessages(['task_id' => 'This task is archived. Restore it before logging time.']);
        }

        $existing = TimeTimer::where('employee_id', $employeeId)->first();
        if ($existing) {
            return $this->sameTaskOrFail($existing, $task);
        }

        try {
            $timer = TimeTimer::create([
                'employee_id' => $employeeId,
                'task_id' => $task->id,
                'description' => $data['description'] ?? null,
                'is_billable' => $data['is_billable'] ?? false,
                'running_since' => now(),
                'started_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another request started one at the same moment.
            return $this->sameTaskOrFail(TimeTimer::where('employee_id', $employeeId)->firstOrFail(), $task);
        }

        return $timer->load('task:id,code,title,project_id');
    }

    public function pause(): TimeTimer
    {
        return DB::transaction(function () {
            $timer = $this->lockedTimer();
            if ($timer->isRunning()) {
                $timer->forceFill(['elapsed_seconds' => $timer->seconds(), 'running_since' => null])->save();
            }

            return $timer->load('task:id,code,title,project_id');
        });
    }

    public function resume(): TimeTimer
    {
        return DB::transaction(function () {
            $timer = $this->lockedTimer();
            if (! $timer->isRunning()) {
                $timer->forceFill(['running_since' => now()])->save();
            }

            return $timer->load('task:id,code,title,project_id');
        });
    }

    /**
     * Log the timer's time and remove it. Returns the new entry, or null when
     * less than a minute was counted.
     *
     * @param  array{timezone?: ?string, description?: ?string, is_billable?: bool}  $data
     */
    public function stop(array $data): ?TimeEntry
    {
        return DB::transaction(function () use ($data) {
            $timer = $this->lockedTimer();
            $seconds = $timer->seconds();
            if ($seconds < 60) {
                $timer->delete();

                return null;
            }

            $step = config('time_tracking.timer_round_to_minutes');
            $minutes = (int) (ceil($seconds / 60 / $step) * $step);
            $timezone = $data['timezone'] ?? config('app.timezone');
            $entry = $this->entries->storeTimeEntry([
                'task_id' => $timer->task_id,
                'work_date' => CarbonImmutable::instance($timer->started_at)->setTimezone($timezone)->toDateString(),
                'minutes' => min($minutes, TimeEntry::MAX_DAILY_MINUTES),
                'is_billable' => $data['is_billable'] ?? $timer->is_billable,
                'description' => $data['description'] ?? $timer->description,
            ]);
            $timer->delete();

            return $entry;
        });
    }

    public function discard(): void
    {
        $this->lockedTimer()->delete();
    }

    private function sameTaskOrFail(TimeTimer $timer, Task $task): TimeTimer
    {
        if ($timer->task_id !== $task->id) {
            $code = Task::withoutGlobalScopes()->whereKey($timer->task_id)->value('code');
            throw new ApiException("A timer is already running on {$code}. Stop it first.", 409);
        }

        return $timer->load('task:id,code,title,project_id');
    }

    private function lockedTimer(): TimeTimer
    {
        $timer = TimeTimer::where('employee_id', $this->employeeId())->lockForUpdate()->first();
        if (! $timer) {
            throw new ApiException('No timer is running.', 404);
        }

        return $timer;
    }

    private function employeeId(): int
    {
        $employeeId = auth('api')->user()->employee_id;
        if (! $employeeId) {
            throw new ApiException('Your account is not linked to an employee, so you cannot log time.', 403);
        }

        return $employeeId;
    }
}
