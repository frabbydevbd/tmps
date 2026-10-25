<?php

namespace App\Services\Insight;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Services\Workload\WorkloadService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Suggests start and due dates for a task from the assignee's working days,
 * the free time left after their other planned work, the estimate and the
 * tasks it waits on. It only suggests: nothing is saved until the user
 * applies the dates, and every suggestion lists why it was made.
 */
final class ScheduleSuggestionService
{
    public function __construct(private readonly WorkloadService $workload) {}

    /**
     * @return array<string, mixed>
     */
    public function suggest(Task $task, ?int $assigneeId = null): array
    {
        if (in_array($task->status?->category, TaskStatus::CLOSED_CATEGORIES, true) || $task->archived_at) {
            throw new ApiException('This task is finished, so there is nothing to schedule.', 422);
        }
        $assigneeId ??= $task->assignee_id;
        if (! $assigneeId) {
            throw ValidationException::withMessages(['assignee_id' => 'Choose who will do the task first.']);
        }
        $this->workload->assertVisible($assigneeId);
        if (! $task->estimate_minutes) {
            throw ValidationException::withMessages(['estimate_minutes' => 'Add an estimate first; the dates depend on how long the task takes.']);
        }

        $person = Employee::withoutGlobalScopes()->findOrFail($assigneeId, ['id', 'name']);
        $today = CarbonImmutable::today();
        $reasons = [];
        [$earliest, $waitReasons] = $this->earliestStart($task, $today);
        $reasons = [...$reasons, ...$waitReasons];

        $horizon = (int) config('insights.scheduling.horizon_days');
        $minFree = (int) config('insights.scheduling.min_free_minutes');
        $days = $this->workload->dailyLoad($assigneeId, $earliest, $earliest->addDays($horizon - 1), $task->id);

        $schedule = $this->workload->scheduleOn($assigneeId, $earliest);
        $reasons[] = "Estimate {$this->hours($task->estimate_minutes)}; {$person->name} works {$this->hours($schedule->daily_minutes)} a day on ".$this->weekdays($schedule->working_days ?? []).'.';

        $remaining = (int) $task->estimate_minutes;
        $used = [];
        $skippedOff = 0;
        $skippedFull = 0;
        foreach ($days as $day) {
            if (! $day['working']) {
                $skippedOff += $used ? 1 : 0;

                continue;
            }
            $free = (int) floor($day['capacity_minutes'] - $day['assigned_minutes']);
            if ($free < min($minFree, $remaining)) {
                $skippedFull++;

                continue;
            }
            $take = min($free, $remaining);
            $used[] = ['date' => $day['date'], 'minutes' => $take, 'free_minutes' => $free, 'planned_minutes' => (int) round($day['assigned_minutes'])];
            $remaining -= $take;
            if ($remaining <= 0) {
                break;
            }
        }

        if ($remaining > 0) {
            return [
                'feasible' => false,
                'assignee' => $person->only(['id', 'name']),
                'reasons' => [...$reasons, "{$person->name} does not have {$this->hours($task->estimate_minutes)} of free time in the next {$horizon} days. Consider another person or a smaller estimate."],
                'rules_version' => config('insights.rules_version'),
            ];
        }

        $start = $used[0]['date'];
        $due = end($used)['date'];
        $reasons[] = $skippedFull
            ? "{$person->name} is fully booked on {$skippedFull} working day".($skippedFull === 1 ? '' : 's').' before then, so the work starts on '.$this->day($start).'.'
            : "{$person->name} has free time from ".$this->day($start).'.';
        $reasons[] = 'Planned over '.count($used).' working day'.(count($used) === 1 ? '' : 's').': '.collect($used)->map(fn ($day) => $this->day($day['date']).' '.$this->hours($day['minutes']))->implode(', ').'.';
        if ($skippedOff) {
            $reasons[] = "Skips {$skippedOff} day".($skippedOff === 1 ? '' : 's').' off in between.';
        }
        if ($task->due_date) {
            $current = CarbonImmutable::parse($task->due_date);
            $late = $current->diffInDays(CarbonImmutable::parse($due), false);
            $reasons[] = $late > 0
                ? 'Finishes '.(int) $late.' day'.($late === 1 ? '' : 's').' after the current due date ('.$this->day($current->toDateString()).').'
                : 'Fits before the current due date ('.$this->day($current->toDateString()).').';
        }

        return [
            'feasible' => true,
            'assignee' => $person->only(['id', 'name']),
            'start_date' => $start,
            'due_date' => $due,
            'days' => $used,
            'later_than_due' => $task->due_date ? $due > CarbonImmutable::parse($task->due_date)->toDateString() : false,
            'reasons' => $reasons,
            'rules_version' => config('insights.rules_version'),
        ];
    }

    /**
     * Today, or the day after the last open task this one waits on is due.
     *
     * @return array{0: CarbonImmutable, 1: array<int, string>}
     */
    private function earliestStart(Task $task, CarbonImmutable $today): array
    {
        $earliest = $today;
        $reasons = [];
        $blockers = $task->blockedBy()->withoutGlobalScopes()->open()->get(['tasks.id', 'tasks.code', 'tasks.due_date']);

        foreach ($blockers as $blocker) {
            if (! $blocker->due_date) {
                $reasons[] = "{$blocker->code} blocks this task but has no due date, so the suggestion assumes it is done in time.";

                continue;
            }
            $after = CarbonImmutable::parse($blocker->due_date)->addDay();
            if ($after->gt($earliest)) {
                $earliest = $after;
                $reasons[] = "Waits for {$blocker->code}, due ".$this->day(CarbonImmutable::parse($blocker->due_date)->toDateString()).'.';
            }
        }

        return [$earliest, $reasons];
    }

    private function hours(int $minutes): string
    {
        $hours = round($minutes / 60, 1);

        return (fmod($hours, 1.0) === 0.0 ? (int) $hours : $hours).'h';
    }

    private function day(string $date): string
    {
        return CarbonImmutable::parse($date)->format('D j M');
    }

    /**
     * @param  array<int, int>  $isoDays
     */
    private function weekdays(array $isoDays): string
    {
        $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $order = [6, 7, 1, 2, 3, 4, 5];

        return collect($order)->filter(fn (int $day) => in_array($day, $isoDays, true))->map(fn (int $day) => $names[$day])->implode(', ') ?: 'no days';
    }
}
