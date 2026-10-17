<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TaskService
{
    /**
     * Fields whose changes are written to the activity history on update.
     */
    private const TRACKED_FIELDS = [
        'title', 'description', 'acceptance_criteria', 'priority', 'start_date', 'due_date',
        'estimate_minutes', 'branch_id', 'department_id', 'team_id', 'parent_id', 'assignee_id',
    ];

    public function __construct(protected TaskActivityService $activityService) {}

    public function getAllTask(array $data): LengthAwarePaginator
    {
        $sortBy = in_array($data['sort_by'] ?? null, Task::SORTABLE_COLUMNS, true) ? $data['sort_by'] : 'id';
        $sortDirection = ($data['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return Task::with($this->listRelations())
            ->withCount($this->subtaskCounts())
            ->accessible()
            ->dataFilter($data)
            ->orderBy("tasks.{$sortBy}", $sortDirection)
            ->orderByDesc('tasks.id')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTask(array $data): Task
    {
        $data = $this->normalizeIds($data);
        $user = auth('api')->user();
        $this->assertOrganizationAccessible($data, $user);

        $parent = $this->resolveParent($data['parent_id'] ?? null, $data['company_id']);
        if ($parent && $this->depthOf($parent) + 1 > Task::MAX_DEPTH) {
            throw new ApiException('Subtasks can be nested at most '.Task::MAX_DEPTH.' levels deep.', 422);
        }

        $memberIds = array_values(array_unique($data['member_ids'] ?? []));
        $followerIds = array_values(array_unique($data['follower_ids'] ?? []));
        unset($data['member_ids'], $data['follower_ids'], $data['lock_version']);

        $this->assertAssignableEmployees(
            array_filter([$data['assignee_id'] ?? null, ...$memberIds, ...$followerIds]),
            $data['company_id']
        );

        $statusId = TaskStatus::where('is_default', true)->where('is_active', true)->value('id');
        if (! $statusId) {
            throw new ApiException('No default task status is configured.', 422);
        }

        $task = DB::transaction(function () use ($data, $statusId, $memberIds, $followerIds, $user) {
            $task = Task::create([
                ...$data,
                'task_status_id' => $statusId,
                'origin_type' => Task::ORIGIN_MANUAL,
            ]);
            $task->forceFill(['code' => Task::codeFor($task->id)])->saveQuietly();

            $task->members()->attach($memberIds, ['created_by' => $user->id]);
            $task->followers()->attach($followerIds, ['created_by' => $user->id]);

            $this->activityService->record($task, 'created');

            return $task;
        });

        return $this->showTask($task);
    }

    public function showTask(Task $task): Task
    {
        $task->load([
            ...$this->listRelations(),
            'branch:id,name',
            'department:id,name',
            'team:id,name',
            'members:id,name,code,image',
            'followers:id,name,code,image',
            'archivedBy:id,name,image,email',
            'children' => fn ($query) => $query->accessible()
                ->with(['status:id,name,category,color', 'assignee:id,name,code,image'])
                ->select('id', 'code', 'title', 'parent_id', 'task_status_id', 'assignee_id', 'priority', 'due_date', 'archived_at'),
        ])->loadCount($this->subtaskCounts());

        $task->setRelation('allowedStatuses', $this->allowedStatuses($task));

        $user = auth('api')->user();
        $task->abilities = [
            'manage' => $task->isManageableBy($user),
            'transition' => $task->isTransitionableBy($user),
            'following' => $user->employee_id !== null && $task->followers->contains('id', $user->employee_id),
        ];

        return $task;
    }

    public function updateTask(array $data, Task $task): Task
    {
        $data = $this->normalizeIds($data);
        $user = auth('api')->user();
        $this->assertWritable($task);
        $this->assertManageable($task, $user);

        if ($data['company_id'] !== $task->company_id) {
            throw new ApiException('The company of an existing task cannot be changed.', 422);
        }
        $this->assertOrganizationAccessible($data, $user);

        $memberIds = array_key_exists('member_ids', $data) ? array_values(array_unique($data['member_ids'] ?? [])) : null;
        $followerIds = array_key_exists('follower_ids', $data) ? array_values(array_unique($data['follower_ids'] ?? [])) : null;
        $expectedVersion = (int) $data['lock_version'];
        unset($data['member_ids'], $data['follower_ids'], $data['lock_version'], $data['company_id']);

        $newEmployeeIds = array_filter([
            ($data['assignee_id'] ?? null) !== $task->assignee_id ? ($data['assignee_id'] ?? null) : null,
            ...array_diff($memberIds ?? [], $task->members()->pluck('employees.id')->all()),
            ...array_diff($followerIds ?? [], $task->followers()->pluck('employees.id')->all()),
        ]);
        $this->assertAssignableEmployees($newEmployeeIds, $task->company_id);

        DB::transaction(function () use ($task, $data, $memberIds, $followerIds, $expectedVersion, $user) {
            $locked = Task::withoutGlobalScopes()->lockForUpdate()->findOrFail($task->id);
            if ($locked->lock_version !== $expectedVersion) {
                throw new ApiException('This task was changed by someone else. Reload it and try again.', 409);
            }

            if (($data['parent_id'] ?? null) !== $locked->parent_id) {
                $this->assertValidParent($locked, $data['parent_id'] ?? null);
            }

            $task->fill($data);
            $changes = $this->trackedChanges($task);
            $task->lock_version = $locked->lock_version + 1;
            $task->save();

            if ($changes) {
                $this->activityService->record($task, 'updated', $changes);
            }

            if ($memberIds !== null) {
                $this->syncEmployees($task, 'members', $memberIds, $user);
            }

            if ($followerIds !== null) {
                $this->syncEmployees($task, 'followers', $followerIds, $user);
            }
        });

        return $this->showTask($task->refresh());
    }

    public function archiveTask(Task $task, ?string $reason): Task
    {
        $this->assertManageable($task, auth('api')->user());

        if ($task->isArchived()) {
            throw new ApiException('This task is already archived.', 422);
        }

        if ($task->children()->withoutGlobalScopes()->whereNull('archived_at')->exists()) {
            throw new ApiException('Archive or move its subtasks before archiving this task.', 422);
        }

        DB::transaction(function () use ($task, $reason) {
            $task->forceFill([
                'archived_at' => now(),
                'archived_by' => auth('api')->id(),
                'lock_version' => $task->lock_version + 1,
            ])->save();

            $this->activityService->record($task, 'archived', null, $reason);
        });

        return $this->showTask($task);
    }

    public function restoreTask(Task $task): Task
    {
        $this->assertManageable($task, auth('api')->user());

        if (! $task->isArchived()) {
            throw new ApiException('This task is not archived.', 422);
        }

        if ($task->parent_id && Task::withoutGlobalScopes()->whereKey($task->parent_id)->whereNotNull('archived_at')->exists()) {
            throw new ApiException('Restore the parent task first.', 422);
        }

        DB::transaction(function () use ($task) {
            $task->forceFill([
                'archived_at' => null,
                'archived_by' => null,
                'lock_version' => $task->lock_version + 1,
            ])->save();

            $this->activityService->record($task, 'restored');
        });

        return $this->showTask($task);
    }

    /**
     * Move a task to another workflow status. Completing or cancelling needs all
     * subtasks closed; cancelling and reopening need a reason.
     */
    public function transitionTask(Task $task, array $data): Task
    {
        $this->assertWritable($task);
        if (! $task->isTransitionableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to change the status of this task.', 403);
        }

        $reason = $data['reason'] ?? null;

        DB::transaction(function () use ($task, $data, $reason) {
            $locked = Task::withoutGlobalScopes()->with('status')->lockForUpdate()->findOrFail($task->id);
            $from = $locked->status;
            $to = TaskStatus::findOrFail($data['task_status_id']);

            if (! $from->canTransitionTo($to)) {
                throw new ApiException("A task cannot move from {$from->name} to {$to->name}.", 422);
            }

            $isClosing = $to->isClosed() && ! $from->isClosed();
            $isReopening = $from->isClosed() && ! $to->isClosed();

            if ($isClosing && $this->hasOpenSubtasks($locked)) {
                throw new ApiException('Complete or cancel all subtasks first.', 422);
            }

            if (($to->category === TaskStatus::CATEGORY_CANCELLED || $isReopening) && blank($reason)) {
                throw new ApiException('A reason is required to cancel or reopen a task.', 422);
            }

            $task->forceFill([
                'task_status_id' => $to->id,
                'completed_at' => $to->category === TaskStatus::CATEGORY_DONE ? now() : null,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            $event = match (true) {
                $to->category === TaskStatus::CATEGORY_DONE => 'completed',
                $to->category === TaskStatus::CATEGORY_CANCELLED => 'cancelled',
                $isReopening => 'reopened',
                default => 'status_changed',
            };

            $this->activityService->record($task, $event, [
                'task_status_id' => [
                    'from' => ['id' => $from->id, 'name' => $from->name],
                    'to' => ['id' => $to->id, 'name' => $to->name],
                ],
            ], $reason);
        });

        return $this->showTask($task->refresh());
    }

    public function followTask(Task $task): Task
    {
        $user = auth('api')->user();
        if (! $user->employee_id) {
            throw new ApiException('Only users linked to an employee can follow tasks.', 422);
        }

        if (! $task->followers()->whereKey($user->employee_id)->exists()) {
            $task->followers()->attach($user->employee_id, ['created_by' => $user->id]);
            $this->activityService->record($task, 'follower_added', ['employee_id' => ['to' => $user->employee_id]]);
        }

        return $this->showTask($task);
    }

    public function unfollowTask(Task $task): Task
    {
        $user = auth('api')->user();
        if ($user->employee_id && $task->followers()->detach($user->employee_id)) {
            $this->activityService->record($task, 'follower_removed', ['employee_id' => ['from' => $user->employee_id]]);
        }

        return $this->showTask($task);
    }

    public function getTaskActivities(Task $task, array $data): LengthAwarePaginator
    {
        return $this->activityService->getTaskActivities($task, $data);
    }

    public function getAllActiveTask(array $data): Collection
    {
        return Task::accessible()
            ->whereNull('archived_at')
            ->when(! empty($data['company_id']), fn (Builder $q) => $q->where('company_id', $data['company_id']))
            ->when(! empty($data['exclude_id']), fn (Builder $q) => $q->whereKeyNot($data['exclude_id']))
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where(function (Builder $sq) use ($data) {
                $sq->where('title', 'like', '%'.$data['search_data'].'%')
                    ->orWhere('code', 'like', '%'.$data['search_data'].'%');
            }))
            ->select('id', 'code', 'title', 'company_id')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    /**
     * Employees the current user may assign: active, inside the user's
     * company/branch scope, and belonging to the task's company (or no company).
     */
    public function getAssignableEmployees(array $data): Collection
    {
        return $this->assignableEmployeeQuery($data['company_id'] ?? null)
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where(function (Builder $sq) use ($data) {
                $sq->where('name', 'like', '%'.$data['search_data'].'%')
                    ->orWhere('code', 'like', '%'.$data['search_data'].'%');
            }))
            ->select('id', 'name', 'code', 'image')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /**
     * Cast incoming ID fields to integers so comparisons with stored values are exact.
     */
    private function normalizeIds(array $data): array
    {
        foreach (['company_id', 'branch_id', 'department_id', 'team_id', 'parent_id', 'assignee_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $data[$field] === null ? null : (int) $data[$field];
            }
        }

        foreach (['member_ids', 'follower_ids'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_map('intval', $data[$field] ?? []);
            }
        }

        return $data;
    }

    private function assignableEmployeeQuery(?int $companyId): Builder
    {
        return Employee::query()
            ->where('is_active', true)
            ->when($companyId, fn (Builder $q) => $q->where(fn (Builder $sq) => $sq
                ->where('company_id', $companyId)
                ->orWhereNull('company_id')));
    }

    /**
     * @param  array<int, int|string>  $employeeIds
     */
    private function assertAssignableEmployees(array $employeeIds, int $companyId): void
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if (! $employeeIds) {
            return;
        }

        $assignable = $this->assignableEmployeeQuery($companyId)->whereIn('id', $employeeIds)->count();
        if ($assignable !== count($employeeIds)) {
            throw new ApiException('One or more selected employees are inactive or outside your access.', 422);
        }
    }

    private function assertOrganizationAccessible(array $data, User $user): void
    {
        isCompanyBranchAccessible([
            'company' => $data['company_id'],
            'branch' => $data['branch_id'] ?? null,
        ], $user);
    }

    private function assertManageable(Task $task, User $user): void
    {
        if (! $task->isManageableBy($user)) {
            throw new ApiException('You are not allowed to manage this task.', 403);
        }
    }

    private function assertWritable(Task $task): void
    {
        if ($task->isArchived()) {
            throw new ApiException('Restore this task before changing it.', 422);
        }
    }

    private function resolveParent(?int $parentId, int $companyId): ?Task
    {
        if (! $parentId) {
            return null;
        }

        $parent = Task::accessible()->find($parentId);
        if (! $parent) {
            throw new ApiException('The selected parent task was not found.', 422);
        }

        if ($parent->isArchived()) {
            throw new ApiException('An archived task cannot have new subtasks.', 422);
        }

        if ($parent->company_id !== $companyId) {
            throw new ApiException('A subtask must belong to the same company as its parent.', 422);
        }

        return $parent;
    }

    /**
     * Reject self-parenting, cycles and over-deep trees. Ancestor rows are
     * locked so two concurrent re-parentings cannot form a cycle.
     */
    private function assertValidParent(Task $task, ?int $parentId): void
    {
        if (! $parentId) {
            return;
        }

        if ($parentId === $task->id) {
            throw new ApiException('A task cannot be its own parent.', 422);
        }

        $this->resolveParent($parentId, $task->company_id);

        $ancestorDepth = 0;
        $currentId = $parentId;
        while ($currentId) {
            if ($currentId === $task->id) {
                throw new ApiException('This parent would create a circular task hierarchy.', 422);
            }

            $ancestorDepth++;
            $currentId = Task::withoutGlobalScopes()->lockForUpdate()->whereKey($currentId)->value('parent_id');
        }

        if ($ancestorDepth + $this->subtreeHeight($task) > Task::MAX_DEPTH) {
            throw new ApiException('Subtasks can be nested at most '.Task::MAX_DEPTH.' levels deep.', 422);
        }
    }

    /**
     * Level of a task in its tree, the root being level one.
     */
    private function depthOf(Task $task): int
    {
        $depth = 1;
        $parentId = $task->parent_id;
        while ($parentId && $depth <= Task::MAX_DEPTH) {
            $depth++;
            $parentId = Task::withoutGlobalScopes()->whereKey($parentId)->value('parent_id');
        }

        return $depth;
    }

    /**
     * Number of levels in the subtree rooted at the task, including itself.
     */
    private function subtreeHeight(Task $task): int
    {
        $height = 1;
        $levelIds = [$task->id];
        while ($levelIds = Task::withoutGlobalScopes()->whereIn('parent_id', $levelIds)->pluck('id')->all()) {
            $height++;
            if ($height > Task::MAX_DEPTH) {
                break;
            }
        }

        return $height;
    }

    private function hasOpenSubtasks(Task $task): bool
    {
        return Task::withoutGlobalScopes()
            ->where('parent_id', $task->id)
            ->whereNull('archived_at')
            ->whereHas('status', fn (Builder $q) => $q->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES))
            ->exists();
    }

    /**
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function trackedChanges(Task $task): array
    {
        $changes = [];
        foreach (self::TRACKED_FIELDS as $field) {
            if ($task->isDirty($field)) {
                $from = $task->getOriginal($field);
                $to = $task->getAttribute($field);
                $changes[$field] = [
                    'from' => $from instanceof \DateTimeInterface ? $from->format('Y-m-d') : $from,
                    'to' => $to instanceof \DateTimeInterface ? $to->format('Y-m-d') : $to,
                ];
            }
        }

        return $changes;
    }

    /**
     * @param  'members'|'followers'  $relation
     * @param  array<int, int>  $employeeIds
     */
    private function syncEmployees(Task $task, string $relation, array $employeeIds, User $user): void
    {
        $currentIds = $task->{$relation}()->pluck('employees.id')->all();
        $attached = array_values(array_diff($employeeIds, $currentIds));
        $detached = array_values(array_diff($currentIds, $employeeIds));
        $singular = rtrim($relation, 's');

        if ($attached) {
            $task->{$relation}()->attach($attached, ['created_by' => $user->id]);
            $this->activityService->record($task, "{$singular}_added", ['employee_ids' => ['to' => $attached]]);
        }

        if ($detached) {
            $task->{$relation}()->detach($detached);
            $this->activityService->record($task, "{$singular}_removed", ['employee_ids' => ['from' => $detached]]);
        }
    }

    /**
     * Statuses this task may move to from its current status.
     */
    private function allowedStatuses(Task $task): Collection
    {
        $current = $task->status->loadMissing('nextStatuses:id');

        return TaskStatus::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'category', 'color', 'is_active'])
            ->filter(fn (TaskStatus $status) => $current->canTransitionTo($status))
            ->values();
    }

    /**
     * @return array<int|string, mixed>
     */
    private function listRelations(): array
    {
        return [
            'company:id,name',
            'status:id,name,category,color',
            'assignee:id,name,code,image',
            'parent' => fn ($query) => $query->accessible()->select('id', 'code', 'title'),
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ];
    }

    /**
     * @return array<string, \Closure>
     */
    private function subtaskCounts(): array
    {
        return [
            'children as subtasks_count' => fn (Builder $q) => $q->withoutGlobalScopes()->whereNull('archived_at'),
            'children as open_subtasks_count' => fn (Builder $q) => $q->withoutGlobalScopes()
                ->whereNull('archived_at')
                ->whereHas('status', fn (Builder $sq) => $sq->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES)),
        ];
    }
}
