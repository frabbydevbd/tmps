<?php

namespace App\Services\Report;

use App\Models\Task\Task;
use App\Models\Task\TaskRecurrence;
use App\Models\Task\TaskStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How the occurrences of repeating tasks turned out: done on time, done
 * late, missed, skipped or still to come, per series.
 */
final class RecurringTaskReport
{
    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function build(array $filters, array $period): array
    {
        $today = today()->toDateString();
        $effectiveDue = 'COALESCE(tasks.due_date, tasks.occurrence_date)';

        $occurrences = Task::query()->accessible()
            ->whereNotNull('tasks.recurrence_id')
            ->whereNull('tasks.archived_at')
            ->whereBetween(DB::raw($effectiveDue), [$period['from'], $period['to']])
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('tasks.project_id', $filters['project_id']))
            ->when(! empty($filters['company_id']), fn (Builder $q) => $q->where('tasks.company_id', $filters['company_id']))
            ->with(['status:id,category', 'assignee:id,name'])
            ->orderBy(DB::raw($effectiveDue))
            ->get(['tasks.id', 'tasks.code', 'tasks.title', 'tasks.recurrence_id', 'tasks.occurrence_date', 'tasks.due_date', 'tasks.completed_at', 'tasks.task_status_id', 'tasks.assignee_id'])
            ->each(fn (Task $task) => $task->setAttribute('outcome', $this->outcome($task, $today)));

        $series = TaskRecurrence::query()->whereIn('id', $occurrences->pluck('recurrence_id')->unique())->get()->keyBy('id');

        $rows = $occurrences->groupBy('recurrence_id')->map(function (Collection $group, $recurrenceId) use ($series) {
            $latest = $group->last();
            $counts = $this->counts($group);

            return [
                'key' => (int) $recurrenceId,
                'label' => $latest->title,
                'code' => $latest->code,
                'schedule' => $series[$recurrenceId]?->summary(),
                'is_active' => (bool) $series[$recurrenceId]?->is_active,
                'assignee' => $latest->assignee?->name,
                ...$counts,
                'last_missed' => $group->where('outcome', 'missed')->last()?->getAttribute('effective_due'),
            ];
        })->sortBy([['missed', 'desc'], ['completion_percent', 'asc']])->values();

        return [
            'filters' => $period,
            'totals' => ['series' => $rows->count(), ...$this->counts($occurrences)],
            'rows' => $rows->all(),
            'definitions' => [
                'Scope: occurrences of repeating tasks you can open, whose due date (or occurrence date when there is no due date) falls in the period. Archived occurrences are left out.',
                'Done on time = completed on or before its due date; done late = completed after it.',
                'Missed = still open after its due date. Skipped = cancelled. Upcoming = open and not yet due.',
                'Completion % = done ÷ (all occurrences − upcoming). On time % = done on time ÷ done.',
            ],
        ];
    }

    /**
     * @return array<int, array<int, string|int|null>>
     */
    public function csv(array $data): array
    {
        return [
            ['Series', 'Schedule', 'Assignee', 'Occurrences', 'Done on time', 'Done late', 'Missed', 'Skipped', 'Upcoming', 'Completion %', 'On time %'],
            ...array_map(fn ($row) => [
                $row['label'], $row['schedule'], $row['assignee'], $row['total'], $row['on_time'], $row['late'],
                $row['missed'], $row['skipped'], $row['upcoming'], $row['completion_percent'], $row['on_time_percent'],
            ], $data['rows']),
        ];
    }

    private function outcome(Task $task, string $today): string
    {
        $due = ($task->due_date ?? $task->occurrence_date)?->toDateString();
        $task->setAttribute('effective_due', $due);
        $category = $task->status?->category;

        if ($category === TaskStatus::CATEGORY_DONE) {
            $completed = $task->completed_at ? CarbonImmutable::parse($task->completed_at)->toDateString() : null;

            return $due && $completed && $completed > $due ? 'late' : 'on_time';
        }
        if ($category === TaskStatus::CATEGORY_CANCELLED) {
            return 'skipped';
        }

        return $due && $due < $today ? 'missed' : 'upcoming';
    }

    /**
     * @return array{total: int, on_time: int, late: int, missed: int, skipped: int, upcoming: int, completion_percent: ?int, on_time_percent: ?int}
     */
    private function counts(Collection $occurrences): array
    {
        $count = fn (string $outcome) => $occurrences->where('outcome', $outcome)->count();
        [$onTime, $late, $missed, $skipped, $upcoming] = [$count('on_time'), $count('late'), $count('missed'), $count('skipped'), $count('upcoming')];
        $done = $onTime + $late;
        $settled = $occurrences->count() - $upcoming;

        return [
            'total' => $occurrences->count(),
            'on_time' => $onTime,
            'late' => $late,
            'missed' => $missed,
            'skipped' => $skipped,
            'upcoming' => $upcoming,
            'completion_percent' => $settled ? (int) round($done * 100 / $settled) : null,
            'on_time_percent' => $done ? (int) round($onTime * 100 / $done) : null,
        ];
    }
}
