<?php

namespace App\Services\Task;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskOrgUnit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Keeps a task's organization units in line with its people:
 * - every assignee and supporting member contributes a snapshot of their
 *   company, branch, department and team, taken when they joined the task;
 *   existing snapshots are never refreshed, so history stays stable;
 * - a task without people keeps one fallback unit: its creator's unit, or
 *   just its home company when the creator has no employee record.
 * The task's own branch/department/team columns mirror its primary unit
 * (assignee first) for display and backwards compatibility.
 */
final class TaskOrgUnitService
{
    /**
     * @param  Task|null  $inheritFrom  when the task has no people, copy this task's fallback units
     *                                  instead of deriving them from the creator (used for generated occurrences)
     */
    public function sync(Task $task, ?Task $inheritFrom = null): void
    {
        $wanted = $this->wantedPeople($task);
        $units = $task->orgUnits()->get();

        $this->syncPeopleUnits($task, $units, $wanted);

        $fallbacks = $units->whereNotIn('source', TaskOrgUnit::PEOPLE_SOURCES);
        if ($wanted->isNotEmpty()) {
            $fallbacks->each->delete();
        } elseif ($fallbacks->isEmpty()) {
            $this->createFallbackUnits($task, $inheritFrom);
        }

        $this->mirrorPrimaryUnit($task);
    }

    /**
     * employee id => source, the assignee taking precedence over membership.
     *
     * @return Collection<int, string>
     */
    private function wantedPeople(Task $task): Collection
    {
        $wanted = collect($task->members()->pluck('employees.id'))
            ->mapWithKeys(fn ($id) => [(int) $id => TaskOrgUnit::SOURCE_MEMBER]);

        if ($task->assignee_id) {
            $wanted[$task->assignee_id] = TaskOrgUnit::SOURCE_ASSIGNEE;
        }

        return $wanted;
    }

    /**
     * @param  Collection<int, TaskOrgUnit>  $units
     * @param  Collection<int, string>  $wanted
     */
    private function syncPeopleUnits(Task $task, Collection $units, Collection $wanted): void
    {
        $existing = $units->whereIn('source', TaskOrgUnit::PEOPLE_SOURCES)->keyBy('employee_id');

        foreach ($existing as $employeeId => $unit) {
            if (! $wanted->has($employeeId)) {
                $unit->delete();
            } elseif ($unit->source !== $wanted[$employeeId]) {
                $unit->update(['source' => $wanted[$employeeId]]);
            }
        }

        $missing = $wanted->keys()->diff($existing->keys());
        if ($missing->isEmpty()) {
            return;
        }

        Employee::withoutGlobalScopes()->whereIn('id', $missing)->get()
            ->each(fn (Employee $employee) => $task->orgUnits()->create([
                'source' => $wanted[$employee->id],
                'employee_id' => $employee->id,
                ...$this->unitOf($employee, $task->company_id),
            ]));
    }

    private function createFallbackUnits(Task $task, ?Task $inheritFrom): void
    {
        $inherited = $inheritFrom?->orgUnits()->whereNotIn('source', TaskOrgUnit::PEOPLE_SOURCES)->get() ?? collect();
        if ($inherited->isNotEmpty()) {
            $inherited->each(fn (TaskOrgUnit $unit) => $task->orgUnits()->create(
                $unit->only(['source', 'employee_id', 'company_id', 'branch_id', 'department_id', 'team_id'])
            ));

            return;
        }

        $creator = $task->created_by
            ? Employee::withoutGlobalScopes()->find(User::whereKey($task->created_by)->value('employee_id'))
            : null;

        $task->orgUnits()->create($creator
            ? ['source' => TaskOrgUnit::SOURCE_CREATOR, 'employee_id' => $creator->id, ...$this->unitOf($creator, $task->company_id)]
            : ['source' => TaskOrgUnit::SOURCE_MANUAL, 'company_id' => $task->company_id]);
    }

    /**
     * An employee's unit; employees without a company fall back to the task's home company.
     *
     * @return array{company_id: int, branch_id: int|null, department_id: int|null, team_id: int|null}
     */
    private function unitOf(Employee $employee, int $homeCompanyId): array
    {
        $ownCompany = $employee->company_id !== null;

        return [
            'company_id' => $employee->company_id ?? $homeCompanyId,
            'branch_id' => $ownCompany ? $employee->branch_id : null,
            'department_id' => $ownCompany ? $employee->department_id : null,
            'team_id' => $ownCompany ? $employee->team_id : null,
        ];
    }

    private function mirrorPrimaryUnit(Task $task): void
    {
        $units = $task->orgUnits()->get();
        $primary = $units->firstWhere('source', TaskOrgUnit::SOURCE_ASSIGNEE)
            ?? $units->firstWhere('company_id', $task->company_id)
            ?? $units->first();

        $task->forceFill([
            'branch_id' => $primary?->company_id === $task->company_id ? $primary->branch_id : null,
            'department_id' => $primary?->company_id === $task->company_id ? $primary->department_id : null,
            'team_id' => $primary?->company_id === $task->company_id ? $primary->team_id : null,
        ])->saveQuietly();
    }
}
