<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskRecurrence;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Recurring task series. The task a rule is set on becomes the first
 * occurrence and the blueprint for later ones. Generation is idempotent: the
 * series row is locked while generating and (recurrence_id, occurrence_date)
 * is unique on tasks.
 */
final class TaskRecurrenceService
{
    public function __construct(
        protected RecurrenceCalculator $calculator,
        protected TaskActivityService $activityService,
        protected TaskService $taskService,
        protected TaskOrgUnitService $orgUnits,
    ) {}

    public function setRecurrence(Task $task, array $data): Task
    {
        $this->assertManageable($task);

        if ($task->parent_id) {
            throw new ApiException('Only top-level tasks can repeat.', 422);
        }

        DB::transaction(function () use ($task, $data) {
            $series = $task->recurrence_id
                ? TaskRecurrence::lockForUpdate()->findOrFail($task->recurrence_id)
                : null;

            $series ? $this->updateSeries($task, $series, $data) : $this->createSeries($task, $data);
        });

        return $this->taskService->showTask($task->refresh());
    }

    public function stopRecurrence(Task $task): Task
    {
        $this->assertManageable($task);

        if (! $task->recurrence_id) {
            throw new ApiException('This task does not repeat.', 422);
        }

        DB::transaction(function () use ($task) {
            $series = TaskRecurrence::lockForUpdate()->findOrFail($task->recurrence_id);
            if (! $series->is_active) {
                throw new ApiException('This series is already stopped.', 422);
            }

            $series->update(['is_active' => false, 'stopped_at' => now(), 'next_occurrence_date' => null]);
            $this->activityService->record($series->sourceTask, 'recurrence_stopped', ['rule' => ['from' => $series->summary()]]);
        });

        return $this->taskService->showTask($task->refresh());
    }

    /**
     * Upcoming dates for a rule that is being edited, without saving it.
     *
     * @return array{summary: string, dates: array<int, string>}
     */
    public function preview(Task $task, array $data): array
    {
        $existing = $task->recurrence_id ? TaskRecurrence::find($task->recurrence_id) : null;
        $rule = $this->buildRule($task, $data, $existing);
        $after = $existing?->last_occurrence_date ?? $rule->start_date;
        $count = $existing?->occurrences_count ?? 1;

        return [
            'summary' => $rule->summary(),
            'dates' => $this->calculator->preview($rule, $after, $count),
        ];
    }

    /**
     * Create every scheduled occurrence that is due (date minus lead days on
     * or before today in the series timezone). Safe to run repeatedly.
     */
    public function generateDue(): int
    {
        $created = 0;

        TaskRecurrence::query()
            ->where('is_active', true)
            ->where('generate_when', 'schedule')
            ->whereNotNull('next_occurrence_date')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$created) {
                $created += DB::transaction(function () use ($id) {
                    $series = TaskRecurrence::lockForUpdate()->find($id);
                    if (! $series?->is_active || ! $series->next_occurrence_date) {
                        return 0;
                    }

                    $count = 0;
                    $today = CarbonImmutable::now($series->timezone)->toDateString();
                    while ($series->next_occurrence_date
                        && $series->next_occurrence_date->subDays($series->lead_days)->toDateString() <= $today
                        && $count < TaskRecurrence::MAX_PER_RUN) {
                        if (! $this->createOccurrence($series, $series->next_occurrence_date)) {
                            break;
                        }
                        $count++;
                    }

                    return $count;
                });
            });

        return $created;
    }

    /**
     * In completion mode, closing the latest occurrence creates the next one:
     * the first rule date after it that is today or later in the series
     * timezone. Dates that passed while the task was open are skipped.
     */
    public function handleOccurrenceClosed(Task $task): void
    {
        DB::transaction(function () use ($task) {
            $series = TaskRecurrence::lockForUpdate()->find($task->recurrence_id);
            if (! $series?->is_active
                || $series->generate_when !== 'completion'
                || ! $task->occurrence_date
                || ! $series->last_occurrence_date?->isSameDay($task->occurrence_date)) {
                return;
            }

            $today = CarbonImmutable::parse(CarbonImmutable::now($series->timezone)->toDateString());
            $date = $this->calculator->nextAllowedAfter($series, $series->last_occurrence_date, $series->occurrences_count);
            while ($date && $date->lt($today)) {
                $date = $this->calculator->nextAllowedAfter($series, $date, $series->occurrences_count);
            }

            if ($date) {
                $this->createOccurrence($series, $date);
            } else {
                $series->update(['next_occurrence_date' => null]);
            }
        });
    }

    private function createSeries(Task $task, array $data): void
    {
        $series = $this->buildRule($task, $data);
        $series->fill([
            'occurrences_count' => 1,
            'last_occurrence_date' => $series->start_date,
        ]);
        $series->next_occurrence_date = $this->calculator->nextAllowedAfter($series, $series->start_date, 1);
        $series->save();

        $task->forceFill([
            'recurrence_id' => $series->id,
            'occurrence_date' => $series->start_date,
            'lock_version' => $task->lock_version + 1,
        ])->save();

        $this->activityService->record($task, 'recurrence_set', ['rule' => ['to' => $series->summary()]]);
    }

    private function updateSeries(Task $task, TaskRecurrence $series, array $data): void
    {
        $before = $series->summary();
        $updated = $this->buildRule($task, $data, $series);
        $updated->is_active = true;
        $updated->stopped_at = null;
        $updated->next_occurrence_date = $this->calculator->nextAllowedAfter(
            $updated,
            $updated->last_occurrence_date,
            $updated->occurrences_count,
        );
        $updated->save();

        $this->activityService->record($updated->sourceTask, 'recurrence_updated', ['rule' => [
            'from' => $before,
            'to' => $updated->summary(),
        ]]);
    }

    /**
     * Fill a (new or existing, unsaved) series from request data. The start
     * date anchors the series and cannot change once the series exists.
     */
    private function buildRule(Task $task, array $data, ?TaskRecurrence $existing = null): TaskRecurrence
    {
        $series = $existing ? clone $existing : new TaskRecurrence(['source_task_id' => $task->id]);
        $timezone = $data['timezone'];

        if (! $existing) {
            $start = $data['start_date']
                ?? $task->start_date?->toDateString()
                ?? $task->due_date?->toDateString()
                ?? CarbonImmutable::now($timezone)->toDateString();
            $series->start_date = $start;
            $series->due_offset_days = $task->start_date && $task->due_date
                ? max(0, (int) $task->start_date->diffInDays($task->due_date))
                : 0;
        }

        $startDate = CarbonImmutable::parse($series->start_date);
        if (($data['end_type'] ?? 'never') === 'until' && CarbonImmutable::parse($data['end_date'])->lt($startDate)) {
            throw new ApiException('The end date cannot be before the first occurrence.', 422);
        }

        $series->fill([
            'frequency' => $data['frequency'],
            'interval' => (int) $data['interval'],
            'weekdays' => $data['frequency'] === 'weekly'
                ? collect($data['weekdays'] ?? [$startDate->dayOfWeekIso])->map(fn ($day) => (int) $day)->unique()->sort()->values()->all()
                : null,
            'month_day' => $data['frequency'] === 'monthly' ? (int) ($data['month_day'] ?? $startDate->day) : null,
            'timezone' => $timezone,
            'end_type' => $data['end_type'] ?? 'never',
            'end_date' => ($data['end_type'] ?? null) === 'until' ? $data['end_date'] : null,
            'max_occurrences' => ($data['end_type'] ?? null) === 'count' ? (int) $data['max_occurrences'] : null,
            'generate_when' => $data['generate_when'] ?? 'schedule',
            'lead_days' => (int) ($data['lead_days'] ?? 0),
        ]);

        if ($series->end_type === 'count' && $existing && $series->max_occurrences < $existing->occurrences_count) {
            throw new ApiException("This series already has {$existing->occurrences_count} occurrences.", 422);
        }

        return $series;
    }

    /**
     * Create one occurrence from the series blueprint and advance the series.
     * Returns null (and stops advancing) when the blueprint is archived.
     */
    private function createOccurrence(TaskRecurrence $series, CarbonImmutable $date): ?Task
    {
        $source = Task::withoutGlobalScopes()->with(['tags', 'checklistItems', 'members', 'followers'])->find($series->source_task_id);
        if (! $source || $source->isArchived()) {
            return null;
        }

        $existing = Task::withoutGlobalScopes()->where('recurrence_id', $series->id)->whereDate('occurrence_date', $date)->first();
        $occurrence = $existing ?? $this->insertOccurrence($series, $source, $date);

        $series->forceFill([
            'last_occurrence_date' => $date,
            'occurrences_count' => $existing ? $series->occurrences_count : $series->occurrences_count + 1,
        ]);
        $series->next_occurrence_date = $this->calculator->nextAllowedAfter($series, $date, $series->occurrences_count);
        $series->save();

        return $occurrence;
    }

    private function insertOccurrence(TaskRecurrence $series, Task $source, CarbonImmutable $date): Task
    {
        $activeIds = fn (array $ids) => $ids
            ? Employee::withoutGlobalScopes()
                ->whereIn('id', $ids)
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('company_id', $source->company_id)->orWhereNull('company_id'))
                ->pluck('id')
                ->all()
            : [];

        try {
            $occurrence = $this->taskService->createTaskRecord([
                'company_id' => $source->company_id,
                'branch_id' => $source->branch_id,
                'department_id' => $source->department_id,
                'team_id' => $source->team_id,
                'title' => $source->title,
                'description' => $source->description,
                'acceptance_criteria' => $source->acceptance_criteria,
                'priority' => $source->priority,
                'estimate_minutes' => $source->estimate_minutes,
                'story_points' => $source->story_points,
                'assignee_id' => $activeIds(array_filter([$source->assignee_id]))[0] ?? null,
                'reviewer_id' => $activeIds(array_filter([$source->reviewer_id]))[0] ?? null,
                'project_id' => $source->project?->acceptsTasks() ? $source->project_id : null,
                'start_date' => $date->toDateString(),
                'due_date' => $date->addDays($series->due_offset_days)->toDateString(),
                'task_status_id' => $this->taskService->defaultStatusId(),
                'origin_type' => Task::ORIGIN_RECURRENCE,
                'origin_id' => $series->id,
                'recurrence_id' => $series->id,
                'occurrence_date' => $date->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return Task::withoutGlobalScopes()->where('recurrence_id', $series->id)->whereDate('occurrence_date', $date)->firstOrFail();
        }

        $occurrence->members()->attach($activeIds($source->members->pluck('id')->all()));
        $occurrence->followers()->attach($activeIds($source->followers->pluck('id')->all()));
        $occurrence->tags()->attach($source->tags->pluck('id'));
        foreach ($source->checklistItems as $index => $item) {
            $occurrence->checklistItems()->create(['title' => $item->title, 'display_order' => $index + 1]);
        }
        $this->orgUnits->sync($occurrence, $source);

        return $occurrence;
    }

    private function assertManageable(Task $task): void
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before changing it.', 422);
        }

        if (! $task->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this task.', 403);
        }
    }
}
