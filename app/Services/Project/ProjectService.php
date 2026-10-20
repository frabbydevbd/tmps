<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectService
{
    public function __construct(protected ProjectHealthService $health) {}

    /**
     * Fields whose changes are written to the project history on update.
     */
    private const TRACKED_FIELDS = ['name', 'description', 'manager_id', 'planned_start_date', 'planned_end_date'];

    public function getAllProject(array $data): LengthAwarePaginator
    {
        $sortBy = in_array($data['sort_by'] ?? null, Project::SORTABLE_COLUMNS, true) ? $data['sort_by'] : 'id';
        $sortDirection = ($data['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $projects = Project::with([...$this->listRelations(), 'members:id,name,code,image'])
            ->withCount('members')
            ->accessible()
            ->dataFilter($data)
            ->orderBy("projects.{$sortBy}", $sortDirection)
            ->orderByDesc('projects.id')
            ->paginate($data['paginate'] ?? config('app.paginate'));

        $this->addFigures($projects->getCollection());

        return $projects;
    }

    /**
     * The manager defaults to the creator. The project's company, branch and
     * department are a snapshot of the manager's organization.
     */
    public function storeProject(array $data): Project
    {
        $user = auth('api')->user();
        $data['manager_id'] = isset($data['manager_id']) ? (int) $data['manager_id'] : $user->employee_id;
        if (! $data['manager_id']) {
            throw ValidationException::withMessages(['manager_id' => 'Choose who manages this project.']);
        }

        $memberIds = $this->memberIds($data, $data['manager_id']);
        $this->assertAssignableEmployees([$data['manager_id'], ...$memberIds]);
        $manager = Employee::withoutGlobalScopes()->findOrFail($data['manager_id']);
        if (! $manager->company_id) {
            throw ValidationException::withMessages(['manager_id' => 'The manager must belong to a company.']);
        }

        $project = DB::transaction(function () use ($data, $manager, $memberIds, $user) {
            $project = Project::create([
                ...array_intersect_key($data, array_flip(self::TRACKED_FIELDS)),
                'company_id' => $manager->company_id,
                'branch_id' => $manager->branch_id,
                'department_id' => $manager->department_id,
                'status' => Project::STATUS_PLANNING,
            ]);
            $project->forceFill(['code' => Project::codeFor($project->id)])->saveQuietly();
            $project->members()->attach($memberIds, ['created_by' => $user->id]);
            $this->record($project, 'created');

            return $project;
        });

        return $this->showProject($project);
    }

    public function showProject(Project $project): Project
    {
        $project->load([
            ...$this->listRelations(),
            'branch:id,name',
            'members:id,name,code,image',
            'archivedBy:id,name,image,email',
        ])->loadCount('members');

        $this->addFigures(collect([$project]));
        $project->memberStats = $this->memberTaskStats($project);

        return $project;
    }

    /**
     * Task and milestone figures, health and the viewer's abilities for each
     * project, with one query per figure for the whole set.
     *
     * @param  Collection<int, Project>  $projects
     */
    public function addFigures(Collection $projects): void
    {
        $ids = $projects->pluck('id')->all();
        $stats = $this->taskStats($ids, withBlocked: true);
        $milestoneStats = $this->milestoneStats($ids);
        $facts = $this->healthFacts($projects);
        $user = auth('api')->user();

        $projects->each(function (Project $project) use ($stats, $milestoneStats, $facts, $user) {
            $project->taskStats = $stats[$project->id] ?? $this->emptyStats(withBlocked: true);
            $project->milestoneStats = $milestoneStats[$project->id];
            $project->health = $this->health->evaluate($project, $project->taskStats, $project->milestoneStats, $facts[$project->id] ?? []);
            if ($user) {
                $project->abilities = ['manage' => $project->isManageableBy($user)];
            }
            if ($user?->check('project-budget.access')) {
                $amount = $project->budget_amount !== null ? (float) $project->budget_amount : null;
                $spent = round($facts[$project->id]['spent'] ?? 0, 2);
                $project->budgetSummary = [
                    'amount' => $amount,
                    'currency' => $project->currency ?? config('projects.currency'),
                    'spent' => $spent,
                    'percent_used' => $amount ? (int) floor($spent * 100 / $amount) : null,
                ];
            }
        });
    }

    /**
     * Facts beyond task and milestone figures that health rules use.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, array<string, mixed>>
     */
    public function healthFacts(Collection $projects): array
    {
        $ids = $projects->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        $lateDeliverables = DB::table('project_deliverables')
            ->whereIn('project_id', $ids)
            ->where('status', '!=', ProjectDeliverable::STATUS_ACCEPTED)
            ->where('due_date', '<', now()->toDateString())
            ->groupBy('project_id')
            ->selectRaw('project_id, COUNT(*) as late')
            ->pluck('late', 'project_id');

        $spent = DB::table('project_cost_entries')
            ->whereIn('project_id', $ids)
            ->groupBy('project_id')
            ->selectRaw('project_id, SUM(amount) as spent')
            ->pluck('spent', 'project_id');

        $lateUpstream = ProjectDependencyService::lateUpstreamCounts($ids);

        return collect($ids)->mapWithKeys(fn (int $id) => [$id => [
            'late_deliverables' => (int) ($lateDeliverables[$id] ?? 0),
            'spent' => (float) ($spent[$id] ?? 0),
            'late_upstream' => (int) ($lateUpstream[$id] ?? 0),
        ]])->all();
    }

    /**
     * Each assignee's share of the project's tasks, counted like taskStats:
     * archived tasks are left out and open means neither done nor cancelled.
     *
     * @return array<int, array{employee_id: int, total: int, open: int, done: int, overdue: int}>
     */
    public function memberTaskStats(Project $project): array
    {
        $open = array_diff(array_keys(TaskStatus::CATEGORIES), TaskStatus::CLOSED_CATEGORIES);

        return DB::table('tasks')
            ->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')
            ->where('tasks.project_id', $project->id)
            ->whereNull('tasks.archived_at')
            ->whereNotNull('tasks.assignee_id')
            ->groupBy('tasks.assignee_id')
            ->select('tasks.assignee_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN task_statuses.category IN ('.implode(',', array_fill(0, count($open), '?')).') THEN 1 ELSE 0 END) as open', array_values($open))
            ->selectRaw("SUM(CASE WHEN task_statuses.category = 'done' THEN 1 ELSE 0 END) as done")
            ->selectRaw('SUM(CASE WHEN task_statuses.category IN ('.implode(',', array_fill(0, count($open), '?')).') AND tasks.due_date < ? THEN 1 ELSE 0 END) as overdue', [...array_values($open), now()->toDateString()])
            ->orderBy('tasks.assignee_id')
            ->get()
            ->map(fn (object $row) => [
                'employee_id' => (int) $row->assignee_id,
                'total' => (int) $row->total,
                'open' => (int) $row->open,
                'done' => (int) $row->done,
                'overdue' => (int) $row->overdue,
            ])
            ->all();
    }

    /**
     * Update the given fields only. lock_version guards against overwriting
     * someone else's change.
     */
    public function updateProject(array $data, Project $project): Project
    {
        $user = auth('api')->user();
        $this->assertWritable($project);
        $this->assertManageable($project, $user);

        $fields = array_intersect_key($data, array_flip(self::TRACKED_FIELDS));
        if (array_key_exists('manager_id', $fields)) {
            $fields['manager_id'] = (int) $fields['manager_id'];
        }
        $managerId = $fields['manager_id'] ?? $project->manager_id;
        $memberIds = array_key_exists('member_ids', $data) ? $this->memberIds($data, $managerId) : null;

        $this->assertAssignableEmployees(array_filter([
            $managerId !== $project->manager_id ? $managerId : null,
            ...array_diff($memberIds ?? [], $project->members()->pluck('employees.id')->all()),
        ]));

        DB::transaction(function () use ($project, $fields, $memberIds, $managerId, $data, $user) {
            $locked = Project::lockForUpdate()->findOrFail($project->id);
            if ($locked->lock_version !== (int) $data['lock_version']) {
                throw new ApiException('This project was changed by someone else. Reload it and try again.', 409);
            }

            $project->fill($fields);
            if ($project->planned_start_date && $project->planned_end_date && $project->planned_end_date->lt($project->planned_start_date)) {
                throw ValidationException::withMessages(['planned_end_date' => 'The planned end cannot be before the planned start.']);
            }

            $changes = $this->trackedChanges($project);
            $project->lock_version = $locked->lock_version + 1;
            $project->save();
            if ($changes) {
                $this->record($project, 'updated', $changes);
            }

            // The new manager is no longer listed as a plain member.
            $this->syncMembers($project, $memberIds ?? array_values(array_diff(
                $project->members()->pluck('employees.id')->all(),
                [$managerId],
            )), $user);
        });

        return $this->showProject($project->refresh());
    }

    /**
     * Move a project to another status. Completing needs every task closed,
     * cancelling and reopening need a reason. Actual dates follow the moves.
     */
    public function changeStatus(Project $project, array $data): Project
    {
        $this->assertWritable($project);
        $this->assertManageable($project, auth('api')->user());

        DB::transaction(function () use ($project, $data) {
            $locked = Project::lockForUpdate()->findOrFail($project->id);
            $from = $locked->status;
            $to = $data['status'];
            $reason = $data['reason'] ?? null;

            if (! in_array($to, Project::TRANSITIONS[$from] ?? [], true)) {
                throw new ApiException('A project cannot move from '.Project::STATUSES[$from].' to '.Project::STATUSES[$to].'.', 422);
            }

            $isReopening = in_array($from, Project::CLOSED_STATUSES, true);
            if (($to === Project::STATUS_CANCELLED || $isReopening) && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'A reason is required to cancel or reopen a project.']);
            }

            $openTasks = $this->openTaskCount($project);
            if ($to === Project::STATUS_COMPLETED && $openTasks > 0) {
                throw new ApiException("Close or move the {$openTasks} open task".($openTasks === 1 ? '' : 's').' first.', 422);
            }

            $today = now()->toDateString();
            $project->forceFill([
                'status' => $to,
                'actual_start_date' => $to === Project::STATUS_ACTIVE ? ($locked->actual_start_date ?? $today) : $locked->actual_start_date,
                'actual_end_date' => in_array($to, Project::CLOSED_STATUSES, true) ? $today : null,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            $event = match (true) {
                $to === Project::STATUS_COMPLETED => 'completed',
                $to === Project::STATUS_CANCELLED => 'cancelled',
                $isReopening => 'reopened',
                default => 'status_changed',
            };
            $this->record($project, $event, ['status' => [
                'from' => ['id' => $from, 'name' => Project::STATUSES[$from]],
                'to' => ['id' => $to, 'name' => Project::STATUSES[$to]],
            ]], $reason);
        });

        return $this->showProject($project->refresh());
    }

    /**
     * Archiving hides the project from lists and makes it read-only. Its
     * tasks stay as they are and keep their link to the project.
     */
    public function archiveProject(Project $project, ?string $reason): Project
    {
        $this->assertManageable($project, auth('api')->user());
        if ($project->isArchived()) {
            throw new ApiException('This project is already archived.', 422);
        }

        DB::transaction(function () use ($project, $reason) {
            $project->forceFill(['archived_at' => now(), 'archived_by' => auth('api')->id()])->save();
            $this->record($project, 'archived', null, $reason);
        });

        return $this->showProject($project->refresh());
    }

    public function restoreProject(Project $project): Project
    {
        $this->assertManageable($project, auth('api')->user());
        if (! $project->isArchived()) {
            throw new ApiException('This project is not archived.', 422);
        }

        DB::transaction(function () use ($project) {
            $project->forceFill(['archived_at' => null, 'archived_by' => null])->save();
            $this->record($project, 'restored');
        });

        return $this->showProject($project->refresh());
    }

    public function getProjectActivities(Project $project, array $data): LengthAwarePaginator
    {
        return $project->activities()
            ->with('user:id,name,image,email')
            ->orderByDesc('id')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    /**
     * Projects a task can be added to: visible, not archived and not closed.
     */
    public function getAllActiveProject(array $data): Collection
    {
        return Project::accessible()
            ->whereNull('projects.archived_at')
            ->whereNotIn('projects.status', Project::CLOSED_STATUSES)
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where(fn (Builder $sq) => $sq
                ->where('projects.name', 'like', '%'.$data['search_data'].'%')
                ->orWhere('projects.code', 'like', '%'.$data['search_data'].'%')))
            ->orderBy('projects.name')
            ->limit(50)
            ->get(['projects.id', 'projects.code', 'projects.name', 'projects.status']);
    }

    /**
     * Task figures per project. Archived tasks are left out. Progress is
     * done / (all - cancelled), so cancelled work neither helps nor hurts;
     * every task and subtask counts once, with no weighting. These are
     * project figures and count tasks the viewer may not be able to open.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array<string, int|null>>
     */
    public function taskStats(array $projectIds, bool $withBlocked = false): array
    {
        if (! $projectIds) {
            return [];
        }

        $open = array_diff(array_keys(TaskStatus::CATEGORIES), TaskStatus::CLOSED_CATEGORIES);
        $today = now()->toDateString();
        $rows = DB::table('tasks')
            ->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')
            ->whereIn('tasks.project_id', $projectIds)
            ->whereNull('tasks.archived_at')
            ->groupBy('tasks.project_id')
            ->select('tasks.project_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN task_statuses.category = 'done' THEN 1 ELSE 0 END) as done")
            ->selectRaw("SUM(CASE WHEN task_statuses.category = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN task_statuses.category IN ('in_progress', 'review') THEN 1 ELSE 0 END) as in_progress")
            ->selectRaw('SUM(CASE WHEN task_statuses.category IN ('.implode(',', array_fill(0, count($open), '?')).') AND tasks.due_date < ? THEN 1 ELSE 0 END) as overdue', [...array_values($open), $today])
            ->selectRaw('SUM(CASE WHEN task_statuses.category IN ('.implode(',', array_fill(0, count($open), '?')).') AND tasks.due_date < ? AND tasks.priority = ? THEN 1 ELSE 0 END) as overdue_urgent', [...array_values($open), $today, Task::PRIORITY_URGENT])
            ->get()
            ->keyBy('project_id');

        $blocked = $withBlocked ? $this->blockedCounts($projectIds, $open) : collect();

        return collect($projectIds)->mapWithKeys(function (int $id) use ($rows, $blocked, $withBlocked) {
            $row = $rows->get($id);
            $stats = $this->emptyStats($withBlocked);
            if ($row) {
                $stats['total'] = (int) $row->total;
                $stats['done'] = (int) $row->done;
                $stats['cancelled'] = (int) $row->cancelled;
                $stats['in_progress'] = (int) $row->in_progress;
                $stats['open'] = $stats['total'] - $stats['done'] - $stats['cancelled'];
                $stats['overdue'] = (int) $row->overdue;
                $stats['overdue_urgent'] = (int) $row->overdue_urgent;
                $eligible = $stats['total'] - $stats['cancelled'];
                $stats['percent'] = $eligible > 0 ? (int) floor($stats['done'] * 100 / $eligible) : null;
            }
            if ($withBlocked) {
                $stats['blocked'] = (int) ($blocked[$id] ?? 0);
            }

            return [$id => $stats];
        })->all();
    }

    /**
     * Milestone counts per project. Overdue means open with a past target date.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array{total: int, completed: int, overdue: int, oldest_overdue_date: string|null}>
     */
    public function milestoneStats(array $projectIds): array
    {
        $rows = $projectIds ? DB::table('project_milestones')
            ->whereIn('project_id', $projectIds)
            ->groupBy('project_id')
            ->select('project_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed')
            ->selectRaw('SUM(CASE WHEN completed_at IS NULL AND due_date < ? THEN 1 ELSE 0 END) as overdue', [now()->toDateString()])
            ->selectRaw('MIN(CASE WHEN completed_at IS NULL AND due_date < ? THEN due_date END) as oldest_overdue_date', [now()->toDateString()])
            ->get()
            ->keyBy('project_id') : collect();

        return collect($projectIds)->mapWithKeys(fn (int $id) => [$id => [
            'total' => (int) ($rows->get($id)->total ?? 0),
            'completed' => (int) ($rows->get($id)->completed ?? 0),
            'overdue' => (int) ($rows->get($id)->overdue ?? 0),
            // SQLite keeps dates with a time part; only the day matters.
            'oldest_overdue_date' => isset($rows->get($id)->oldest_overdue_date) ? substr($rows->get($id)->oldest_overdue_date, 0, 10) : null,
        ]])->all();
    }

    /**
     * Open tasks waiting on at least one open task.
     *
     * @param  array<int, int>  $projectIds
     * @param  array<int, string>  $openCategories
     * @return Collection<int, int>
     */
    private function blockedCounts(array $projectIds, array $openCategories): Collection
    {
        return DB::table('tasks')
            ->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')
            ->whereIn('tasks.project_id', $projectIds)
            ->whereNull('tasks.archived_at')
            ->whereIn('task_statuses.category', $openCategories)
            ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('task_dependencies')
                ->join('tasks as blockers', 'blockers.id', '=', 'task_dependencies.depends_on_id')
                ->join('task_statuses as blocker_statuses', 'blocker_statuses.id', '=', 'blockers.task_status_id')
                ->whereColumn('task_dependencies.task_id', 'tasks.id')
                ->whereNull('blockers.archived_at')
                ->whereIn('blocker_statuses.category', $openCategories))
            ->groupBy('tasks.project_id')
            ->selectRaw('tasks.project_id, COUNT(*) as blocked')
            ->pluck('blocked', 'project_id');
    }

    /**
     * @return array<string, int|null>
     */
    private function emptyStats(bool $withBlocked = false): array
    {
        return [
            'total' => 0,
            'open' => 0,
            'in_progress' => 0,
            'done' => 0,
            'cancelled' => 0,
            'overdue' => 0,
            'overdue_urgent' => 0,
            ...($withBlocked ? ['blocked' => 0] : []),
            'percent' => null,
        ];
    }

    private function openTaskCount(Project $project): int
    {
        return $project->tasks()->withoutGlobalScopes()->open()->count();
    }

    /**
     * @return array<int, int>
     */
    private function memberIds(array $data, int $managerId): array
    {
        $memberIds = array_values(array_unique(array_map('intval', $data['member_ids'] ?? [])));
        if (in_array($managerId, $memberIds, true)) {
            throw ValidationException::withMessages(['member_ids' => 'The manager is already part of the project.']);
        }

        return $memberIds;
    }

    /**
     * @param  array<int, int>  $employeeIds
     */
    private function syncMembers(Project $project, array $employeeIds, User $user): void
    {
        $currentIds = $project->members()->pluck('employees.id')->all();
        $attached = array_values(array_diff($employeeIds, $currentIds));
        $detached = array_values(array_diff($currentIds, $employeeIds));

        if ($attached) {
            $project->members()->attach($attached, ['created_by' => $user->id]);
            $this->record($project, 'member_added', ['employees' => ['to' => $this->describeEmployees($attached)]]);
        }

        if ($detached) {
            $project->members()->detach($detached);
            $this->record($project, 'member_removed', ['employees' => ['from' => $this->describeEmployees($detached)]]);
        }
    }

    /**
     * Active employees inside the user's company and branch scope.
     *
     * @param  array<int, int|null>  $employeeIds
     */
    private function assertAssignableEmployees(array $employeeIds): void
    {
        $employeeIds = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if (! $employeeIds) {
            return;
        }

        $found = Employee::query()->where('is_active', true)->whereIn('id', $employeeIds)->count();
        if ($found !== count($employeeIds)) {
            throw new ApiException('One or more selected employees are inactive or outside your access.', 422);
        }
    }

    /**
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function trackedChanges(Project $project): array
    {
        $changes = [];
        foreach (self::TRACKED_FIELDS as $field) {
            if ($project->isDirty($field)) {
                $changes[$field] = [
                    'from' => $this->describeValue($field, $project->getOriginal($field)),
                    'to' => $this->describeValue($field, $project->getAttribute($field)),
                ];
            }
        }

        return $changes;
    }

    private function describeValue(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if ($field === 'manager_id' && $value !== null) {
            return ['id' => (int) $value, 'name' => Employee::withoutGlobalScopes()->whereKey($value)->value('name')];
        }

        return $value;
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<int, array{id: int, name: string|null}>
     */
    private function describeEmployees(array $employeeIds): array
    {
        $names = Employee::withoutGlobalScopes()->whereIn('id', $employeeIds)->pluck('name', 'id');

        return array_map(fn (int $id) => ['id' => $id, 'name' => $names[$id] ?? null], $employeeIds);
    }

    /**
     * @param  array<string, mixed>|null  $changes
     */
    public function record(Project $project, string $event, ?array $changes = null, ?string $reason = null): void
    {
        $project->activities()->create([
            'user_id' => auth('api')->id(),
            'event' => $event,
            'changes' => $changes ?: null,
            'reason' => $reason,
        ]);
    }

    private function assertManageable(Project $project, User $user): void
    {
        if (! $project->isManageableBy($user)) {
            throw new ApiException('You are not allowed to manage this project.', 403);
        }
    }

    private function assertWritable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new ApiException('Restore this project before changing it.', 422);
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function listRelations(): array
    {
        return [
            'company:id,name',
            'department:id,name',
            'manager:id,name,code,image',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ];
    }
}
