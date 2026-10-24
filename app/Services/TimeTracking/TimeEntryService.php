<?php

namespace App\Services\TimeTracking;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use App\Services\Task\TaskActivityService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Time people log against tasks they can see. Everyone logs and changes only
 * their own time; every change is recorded in the task's activity history.
 */
final class TimeEntryService
{
    private const RELATIONS = ['task:id,code,title,estimate_minutes', 'project:id,code,name'];

    public function __construct(private TaskActivityService $activities) {}

    public function getAllTimeEntry(array $data): LengthAwarePaginator
    {
        return TimeEntry::with(self::RELATIONS)
            ->ownedBy()
            ->dataFilter($data)
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTimeEntry(array $data): TimeEntry
    {
        $user = auth('api')->user();
        $employeeId = $this->employeeIdOf($user);
        $task = $this->loggableTask((int) $data['task_id'], $user);

        $entry = DB::transaction(function () use ($data, $employeeId, $task) {
            TimesheetService::assertOpen($employeeId, $data['work_date']);
            $this->assertWithinDailyLimit($employeeId, $data['work_date'], (int) $data['minutes']);

            $entry = TimeEntry::create([
                'employee_id' => $employeeId,
                'task_id' => $task->id,
                'project_id' => $task->project_id,
                'work_date' => $data['work_date'],
                'minutes' => $data['minutes'],
                'is_billable' => $data['is_billable'] ?? false,
                'description' => $data['description'] ?? null,
            ]);

            $this->activities->record($task, 'time_logged', [
                'minutes' => ['from' => null, 'to' => $entry->minutes],
                'work_date' => ['from' => null, 'to' => $entry->work_date->toDateString()],
            ]);

            return $entry;
        });

        return $entry->load(self::RELATIONS);
    }

    public function showTimeEntry(TimeEntry $timeEntry): TimeEntry
    {
        return $timeEntry->load(self::RELATIONS);
    }

    public function updateTimeEntry(array $data, TimeEntry $timeEntry): TimeEntry
    {
        $user = auth('api')->user();
        $task = isset($data['task_id']) && (int) $data['task_id'] !== $timeEntry->task_id
            ? $this->loggableTask((int) $data['task_id'], $user)
            : $timeEntry->task;

        DB::transaction(function () use ($data, $timeEntry, $task) {
            $before = ['minutes' => $timeEntry->minutes, 'work_date' => $timeEntry->work_date->toDateString()];
            // Both the old and the new day must be open.
            TimesheetService::assertOpen($timeEntry->employee_id, $before['work_date']);
            if (isset($data['work_date'])) {
                TimesheetService::assertOpen($timeEntry->employee_id, $data['work_date']);
            }

            $timeEntry->fill([
                ...array_intersect_key($data, array_flip(['work_date', 'minutes', 'is_billable', 'description'])),
                'task_id' => $task->id,
                'project_id' => $task->id === $timeEntry->getOriginal('task_id') ? $timeEntry->project_id : $task->project_id,
            ]);

            $this->assertWithinDailyLimit(
                $timeEntry->employee_id,
                $timeEntry->work_date->toDateString(),
                $timeEntry->minutes,
                $timeEntry->id,
            );

            if (! $timeEntry->isDirty()) {
                return;
            }

            $timeEntry->save();

            $after = ['minutes' => $timeEntry->minutes, 'work_date' => $timeEntry->work_date->toDateString()];
            $changes = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $value];
                }
            }
            $this->activities->record($task, 'time_updated', $changes ?: null);
        });

        return $timeEntry->load(self::RELATIONS);
    }

    public function destroyTimeEntry(TimeEntry $timeEntry): void
    {
        DB::transaction(function () use ($timeEntry) {
            TimesheetService::assertOpen($timeEntry->employee_id, $timeEntry->work_date->toDateString());
            $this->activities->record($timeEntry->task, 'time_removed', [
                'minutes' => ['from' => $timeEntry->minutes, 'to' => null],
                'work_date' => ['from' => $timeEntry->work_date->toDateString(), 'to' => null],
            ]);

            $timeEntry->delete();
        });
    }

    private function employeeIdOf(User $user): int
    {
        if (! $user->employee_id) {
            throw new ApiException('Your account is not linked to an employee, so you cannot log time.', 403);
        }

        return $user->employee_id;
    }

    /**
     * A task the user can see that is not archived.
     */
    private function loggableTask(int $taskId, User $user): Task
    {
        $task = Task::query()->accessible($user)->whereKey($taskId)->first();

        if (! $task) {
            throw ValidationException::withMessages(['task_id' => 'You cannot log time on this task.']);
        }

        if ($task->isArchived()) {
            throw ValidationException::withMessages(['task_id' => 'This task is archived. Restore it before logging time.']);
        }

        return $task;
    }

    /**
     * One person cannot log more than a full day on a single date. The rows
     * are locked so two parallel requests cannot both pass the check.
     */
    private function assertWithinDailyLimit(int $employeeId, string $workDate, int $minutes, ?int $ignoreId = null): void
    {
        $logged = (int) TimeEntry::query()
            ->where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->lockForUpdate()
            ->get(['minutes'])
            ->sum('minutes');

        if ($logged + $minutes > TimeEntry::MAX_DAILY_MINUTES) {
            $left = max(0, TimeEntry::MAX_DAILY_MINUTES - $logged);

            throw ValidationException::withMessages([
                'minutes' => "You can log at most 24 hours on one day. {$left} minutes are left on this date.",
            ]);
        }
    }
}
