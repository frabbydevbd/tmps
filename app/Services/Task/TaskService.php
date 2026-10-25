<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\Task\TaskTag;
use App\Models\Task\TaskTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TaskService
{
    /**
     * Activity events that record a review outcome.
     */
    private const REVIEW_EVENTS = ['review_approved', 'review_changes_requested'];

    /**
     * Fields whose changes are written to the activity history on update.
     */
    private const TRACKED_FIELDS = [
        'title', 'description', 'acceptance_criteria', 'priority', 'start_date', 'due_date',
        'estimate_minutes', 'story_points', 'branch_id', 'department_id', 'team_id', 'parent_id', 'project_id', 'milestone_id', 'assignee_id', 'reviewer_id',
    ];

    public function __construct(
        protected TaskActivityService $activityService,
        protected TaskOrgUnitService $orgUnits,
        protected TaskCustomFieldService $customFields,
        protected TaskNotifier $notifier,
    ) {}

    public function getAllTask(array $data): LengthAwarePaginator
    {
        $sortBy = in_array($data['sort_by'] ?? null, Task::SORTABLE_COLUMNS, true) ? $data['sort_by'] : 'id';
        $sortDirection = ($data['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = Task::with([
            ...$this->listRelations(),
            'orgUnits' => fn ($query) => $query->with(['company:id,name', 'branch:id,name', 'department:id,name', 'team:id,name'])
                ->orderByRaw("CASE source WHEN 'assignee' THEN 0 WHEN 'member' THEN 1 ELSE 2 END")->orderBy('id'),
        ])
            ->withCount($this->progressCounts())
            ->withSum('timeEntries as logged_minutes', 'minutes')
            ->accessible()
            ->dataFilter($data);

        // Grouped lists sort by the group first so each group stays together across pages.
        $this->orderByGroup($query, $data['group_by'] ?? null);

        $tasks = $query
            ->orderBy("tasks.{$sortBy}", $sortDirection)
            ->orderByDesc('tasks.id')
            ->paginate($data['paginate'] ?? config('app.paginate'));

        $this->addListAbilities($tasks->getCollection());

        return $tasks;
    }

    /**
     * How many filtered tasks fall in each group, keyed by the group value
     * ('none' for tasks without one). Null when the list is not grouped.
     *
     * @return array<string, int>|null
     */
    public function getTaskGroupCounts(array $data): ?array
    {
        $column = Task::GROUPABLE_COLUMNS[$data['group_by'] ?? ''] ?? null;
        if (! $column) {
            return null;
        }

        return Task::accessible()->dataFilter($data)->toBase()
            ->selectRaw("tasks.{$column} as group_key, count(*) as total")
            ->groupBy("tasks.{$column}")
            ->get()
            ->mapWithKeys(fn ($row) => [(string) ($row->group_key ?? 'none') => (int) $row->total])
            ->all();
    }

    /**
     * Kanban columns: every active status (plus inactive ones that still hold
     * matching tasks) with its task count and first tasks. Passing
     * column_status_id with an offset loads more cards for that column only.
     *
     * @return array{columns: array<int, array{status: TaskStatus, total: int, tasks: Collection}>, transitions: array<int, array<int, int>>}
     */
    public function getTaskBoard(array $data): array
    {
        $perColumn = (int) ($data['per_column'] ?? 20);
        $offset = (int) ($data['offset'] ?? 0);
        $statusFilter = array_map('intval', (array) ($data['task_status_id'] ?? []));
        $filters = array_diff_key($data, array_flip(['task_status_id', 'tree_roots', 'group_by', 'page', 'paginate']));

        $totals = Task::accessible()->dataFilter($filters)->toBase()
            ->selectRaw('tasks.task_status_id, count(*) as total')
            ->groupBy('tasks.task_status_id')
            ->pluck('total', 'task_status_id');

        $statuses = TaskStatus::with('nextStatuses:id')->orderBy('display_order')->orderBy('id')->get()
            ->filter(fn (TaskStatus $status) => $status->is_active || ($totals[$status->id] ?? 0) > 0)
            ->filter(fn (TaskStatus $status) => ! $statusFilter || in_array($status->id, $statusFilter, true))
            ->when(! empty($data['column_status_id']), fn (Collection $statuses) => $statuses
                ->where('id', (int) $data['column_status_id']))
            ->values();

        $columns = $statuses->map(function (TaskStatus $status) use ($filters, $totals, $perColumn, $offset) {
            $tasks = Task::with($this->listRelations())
                ->withCount($this->progressCounts())
                ->withSum('timeEntries as logged_minutes', 'minutes')
                ->accessible()
                ->dataFilter($filters)
                ->where('tasks.task_status_id', $status->id)
                ->orderByDesc('tasks.priority')
                ->orderByRaw('tasks.due_date IS NULL')
                ->orderBy('tasks.due_date')
                ->orderByDesc('tasks.id')
                ->offset($offset)
                ->limit($perColumn)
                ->get();
            $this->addListAbilities($tasks);

            return ['status' => $status, 'total' => (int) ($totals[$status->id] ?? 0), 'tasks' => $tasks];
        });

        $activeStatuses = TaskStatus::where('is_active', true)->get(['id', 'is_active']);
        $transitions = $statuses->mapWithKeys(fn (TaskStatus $status) => [
            $status->id => $activeStatuses->filter(fn (TaskStatus $target) => $status->canTransitionTo($target))->pluck('id')->values()->all(),
        ])->all();

        return ['columns' => $columns->all(), 'transitions' => $transitions];
    }

    /**
     * Tasks whose start-to-due span overlaps the window. A task with only one
     * date is treated as a single day. Dependencies are limited to the tasks
     * returned, so the timeline never reveals tasks the user cannot see.
     *
     * @return array{tasks: Collection, dependencies: Collection, undated_count: int, truncated: bool}
     */
    public function getTaskTimeline(array $data): array
    {
        $limit = Task::TIMELINE_LIMIT;
        $filters = array_diff_key($data, array_flip(['tree_roots', 'group_by', 'page', 'paginate', 'from', 'to']));

        $tasks = Task::with([
            'status:id,name,category,color',
            'assignee:id,name,code,image',
            'project:id,code,name',
            'parent' => fn ($query) => $query->accessible()->select('id', 'code', 'title'),
        ])
            ->withCount(['blockedBy as open_blockers_count' => fn (Builder $q) => $q->withoutGlobalScopes()->open()])
            ->accessible()
            ->dataFilter($filters)
            ->where(fn (Builder $q) => $q->whereNotNull('tasks.start_date')->orWhereNotNull('tasks.due_date'))
            ->whereRaw('COALESCE(tasks.start_date, tasks.due_date) <= ?', [$data['to']])
            ->whereRaw('COALESCE(tasks.due_date, tasks.start_date) >= ?', [$data['from']])
            ->orderByRaw('tasks.project_id IS NULL')
            ->orderBy('tasks.project_id')
            ->orderByRaw('COALESCE(tasks.start_date, tasks.due_date)')
            ->orderBy('tasks.id')
            ->limit($limit + 1)
            ->get();

        $truncated = $tasks->count() > $limit;
        $tasks = $tasks->take($limit)->values();
        $this->addListAbilities($tasks);
        $ids = $tasks->pluck('id');

        $dependencies = DB::table('task_dependencies')
            ->whereIn('task_id', $ids)
            ->whereIn('depends_on_id', $ids)
            ->get(['task_id', 'depends_on_id']);

        $undatedCount = Task::accessible()->dataFilter($filters)
            ->whereNull('tasks.start_date')
            ->whereNull('tasks.due_date')
            ->count();

        return [
            'tasks' => $tasks,
            'dependencies' => $dependencies,
            'undated_count' => $undatedCount,
            'truncated' => $truncated,
        ];
    }

    /**
     * Put the rows of each group together: statuses in workflow order, higher
     * priorities first, and tasks without an assignee or project last.
     */
    private function orderByGroup(Builder $query, ?string $groupBy): void
    {
        match ($groupBy) {
            'status' => $query->orderBy(
                TaskStatus::select('display_order')->whereColumn('task_statuses.id', 'tasks.task_status_id'),
            )->orderBy('tasks.task_status_id'),
            'priority' => $query->orderByDesc('tasks.priority'),
            'assignee' => $query->orderByRaw('tasks.assignee_id IS NULL')
                ->orderBy(Employee::select('name')->whereColumn('employees.id', 'tasks.assignee_id'))
                ->orderBy('tasks.assignee_id'),
            'project' => $query->orderByRaw('tasks.project_id IS NULL')
                ->orderBy(Project::select('name')->whereColumn('projects.id', 'tasks.project_id'))
                ->orderBy('tasks.project_id'),
            default => null,
        };
    }

    /**
     * Lets list views offer inline edits and drags only where the server
     * would accept them.
     */
    private function addListAbilities(Collection $tasks): void
    {
        $user = auth('api')->user();
        $memberTaskIds = $user->employee_id && $tasks->isNotEmpty()
            ? DB::table('task_members')->where('employee_id', $user->employee_id)
                ->whereIn('task_id', $tasks->pluck('id'))->pluck('task_id')->all()
            : [];
        $tasks->each(function (Task $task) use ($user, $memberTaskIds) {
            $manage = $task->isManageableBy($user);
            $task->abilities = [
                'manage' => $manage,
                'transition' => $manage || in_array($task->id, $memberTaskIds),
                'following' => null,
            ];
        });
    }

    /**
     * Counts for the task list header, using the same visibility rules as the
     * list. Archived tasks are excluded.
     *
     * @return array{open: int, in_progress: int, overdue: int, due_this_week: int, completed_this_week: int}
     */
    public function getTaskSummary(array $data): array
    {
        $filters = array_intersect_key($data, array_flip(['company_id', 'involvement']));
        $query = fn () => Task::accessible()->dataFilter($filters);
        $closedStatusIds = TaskStatus::whereIn('category', TaskStatus::CLOSED_CATEGORIES)->pluck('id');
        $activeStatusIds = TaskStatus::whereIn('category', [TaskStatus::CATEGORY_IN_PROGRESS, TaskStatus::CATEGORY_REVIEW])->pluck('id');
        $doneStatusIds = TaskStatus::where('category', TaskStatus::CATEGORY_DONE)->pluck('id');

        return [
            'open' => $query()->whereNotIn('task_status_id', $closedStatusIds)->count(),
            'in_progress' => $query()->whereIn('task_status_id', $activeStatusIds)->count(),
            'overdue' => $query()->whereNotIn('task_status_id', $closedStatusIds)
                ->whereDate('due_date', '<', today())->count(),
            'due_this_week' => $query()->whereNotIn('task_status_id', $closedStatusIds)
                ->whereDate('due_date', '>=', today())
                ->whereDate('due_date', '<=', today()->addDays(6))->count(),
            'completed_this_week' => $query()->whereIn('task_status_id', $doneStatusIds)
                ->where('completed_at', '>=', now()->subDays(7))->count(),
        ];
    }

    /**
     * Create a task, optionally with checklist items, first-level subtasks and
     * a template as its origin. A repeated request_id returns the task the
     * first request created instead of creating another one.
     */
    public function storeTask(array $data): Task
    {
        $data = $this->normalizeIds($data);

        return $this->once($data['request_id'] ?? null, 'store', function () use ($data) {
            $user = auth('api')->user();

            $checklist = array_values(array_filter(array_map('trim', $data['checklist'] ?? [])));
            $subtasks = $data['subtasks'] ?? [];
            $memberIds = array_values(array_unique($data['member_ids'] ?? []));
            $followerIds = array_values(array_unique($data['follower_ids'] ?? []));
            $tagNames = $data['tags'] ?? [];

            $this->assertAssignableEmployees(
                array_filter([$data['assignee_id'] ?? null, $data['reviewer_id'] ?? null, ...$memberIds, ...$followerIds, ...array_column($subtasks, 'assignee_id')]),
            );
            $this->assertReviewerIsNotAssignee($data['reviewer_id'] ?? null, $data['assignee_id'] ?? null);

            $parent = isset($data['parent_id']) ? $this->resolveParent($data['parent_id']) : null;
            $data['company_id'] = $this->resolveHomeCompany($data, $parent, $user);
            if (! empty($data['project_id'])) {
                $this->assertProjectAcceptsTasks($data['project_id']);
            } elseif ($parent?->project_id) {
                $data['project_id'] = $parent->project_id;
                // A subtask joins its parent's milestone unless one was chosen.
                if (! array_key_exists('milestone_id', $data) && $parent->milestone_id && ! $parent->milestone?->isCompleted()) {
                    $data['milestone_id'] = $parent->milestone_id;
                }
            }
            $this->assertMilestoneFits($data['milestone_id'] ?? null, $data['project_id'] ?? null);
            $data['priority'] ??= Task::PRIORITY_MEDIUM;
            $depth = $parent ? $this->depthOf($parent) + 1 : 1;
            if ($depth + ($subtasks ? 1 : 0) > Task::MAX_DEPTH) {
                throw new ApiException('Subtasks can be nested at most '.Task::MAX_DEPTH.' levels deep.', 422);
            }

            $template = $this->resolveTemplate($data['template_id'] ?? null, $data['company_id']);
            unset($data['member_ids'], $data['follower_ids'], $data['tags'], $data['lock_version'], $data['checklist'],
                $data['subtasks'], $data['template_id'], $data['request_id'], $data['branch_id'], $data['department_id'], $data['team_id']);

            $statusId = $this->defaultStatusId();

            $task = DB::transaction(function () use ($data, $statusId, $memberIds, $followerIds, $tagNames, $checklist, $subtasks, $template, $user) {
                $task = $this->createTaskRecord([
                    ...$data,
                    'task_status_id' => $statusId,
                    'origin_type' => $template ? TaskTemplate::ORIGIN : Task::ORIGIN_MANUAL,
                    'origin_id' => $template?->id,
                ]);

                $task->members()->attach($memberIds, ['created_by' => $user->id]);
                $task->followers()->attach($followerIds, ['created_by' => $user->id]);
                $task->tags()->attach($this->resolveTagIds($task->company_id, $tagNames));
                $this->createChecklist($task, $checklist);
                $this->orgUnits->sync($task);

                foreach ($subtasks as $subtask) {
                    $child = $this->createTaskRecord([
                        'company_id' => $task->company_id,
                        'parent_id' => $task->id,
                        'project_id' => $task->project_id,
                        'milestone_id' => $task->milestone_id,
                        'title' => $subtask['title'],
                        'priority' => $subtask['priority'] ?? $task->priority,
                        'estimate_minutes' => $subtask['estimate_minutes'] ?? null,
                        'due_date' => $subtask['due_date'] ?? null,
                        'assignee_id' => isset($subtask['assignee_id']) ? (int) $subtask['assignee_id'] : null,
                        'task_status_id' => $statusId,
                        'origin_type' => $task->origin_type,
                        'origin_id' => $task->origin_id,
                    ]);
                    $this->orgUnits->sync($child);
                }

                return $task;
            });

            $this->notifier->peopleChanged($task, null, null, $memberIds);
            Task::where('parent_id', $task->id)->whereNotNull('assignee_id')->get()
                ->each(fn (Task $child) => $this->notifier->peopleChanged($child, null, null));

            return $this->showTask($task);
        });
    }

    /**
     * Jira-style child task under a parent the user manages. Needs no general
     * create permission: managing the parent is enough.
     */
    public function createSubtask(Task $parent, array $data): Task
    {
        $this->assertWritable($parent);
        $this->assertManageable($parent, auth('api')->user());

        return $this->storeTask([
            ...array_intersect_key($data, array_flip(['title', 'description', 'priority', 'assignee_id', 'due_date', 'estimate_minutes', 'request_id'])),
            'priority' => $data['priority'] ?? $parent->priority,
            'parent_id' => $parent->id,
        ]);
    }

    /**
     * What the quick-create form needs to know: the user's own employee unit
     * (tasks without an assignee go there), or, without one, the companies
     * they may pick from.
     *
     * @return array<string, mixed>
     */
    public function createContext(): array
    {
        $user = auth('api')->user();
        $employee = $user->employee_id
            ? Employee::query()->with(['company:id,name', 'department:id,name', 'team:id,name'])->find($user->employee_id)
            : null;

        return [
            'employee' => $employee?->company_id ? [
                'id' => $employee->id,
                'name' => $employee->name,
                'company' => $employee->company ? ['id' => $employee->company->id, 'name' => $employee->company->name] : null,
                'department' => $employee->department ? ['id' => $employee->department->id, 'name' => $employee->department->name] : null,
                'team' => $employee->team ? ['id' => $employee->team->id, 'name' => $employee->team->name] : null,
            ] : null,
            'default_company' => ($companyId = $this->creatorCompanyId($user))
                ? Company::select('id', 'name')->find($companyId)?->only(['id', 'name'])
                : null,
            'needs_company' => $this->creatorCompanyId($user) === null,
        ];
    }

    /**
     * The creator's company: their employee's company, or the only company
     * they can access when they have no employee record (e.g. a system admin).
     * Null when it is genuinely ambiguous.
     */
    private function creatorCompanyId(User $user): ?int
    {
        $employeeCompanyId = $user->employee_id
            ? Employee::withoutGlobalScopes()->whereKey($user->employee_id)->value('company_id')
            : null;
        if ($employeeCompanyId) {
            return (int) $employeeCompanyId;
        }

        $companyIds = $user->check('all.company.access')
            ? Company::where('is_active', true)->limit(2)->pluck('id')->all()
            : getMyCompanyIds($user->id);

        return count($companyIds) === 1 ? (int) $companyIds[0] : null;
    }

    /**
     * Home company: a subtask's parent company, else the chosen company, else
     * the assignee's, else the creator's. A chosen company must be accessible.
     */
    private function resolveHomeCompany(array $data, ?Task $parent, User $user): int
    {
        if ($parent) {
            if (! empty($data['company_id']) && $data['company_id'] !== $parent->company_id) {
                throw new ApiException('A subtask must belong to the same company as its parent.', 422);
            }

            return $parent->company_id;
        }

        if (! empty($data['company_id'])) {
            isCompanyAccessible($data['company_id'], $user);

            return $data['company_id'];
        }

        $companyId = (! empty($data['assignee_id']) ? Employee::withoutGlobalScopes()->whereKey($data['assignee_id'])->value('company_id') : null)
            ?? $this->creatorCompanyId($user);

        if (! $companyId) {
            throw ValidationException::withMessages(['company_id' => 'Choose a company for this task.']);
        }

        return (int) $companyId;
    }

    /**
     * Copy a task next to the original with the chosen parts. People who are
     * no longer assignable are left out and counted in skipped_people.
     *
     * @param  array{title?: string|null, include_subtasks?: bool, include_checklist?: bool, include_assignees?: bool, include_followers?: bool, include_tags?: bool, include_dates?: bool, include_dependencies?: bool, request_id?: string|null}  $options
     */
    public function duplicateTask(Task $source, array $options): Task
    {
        return $this->once($options['request_id'] ?? null, "duplicate:{$source->id}", function () use ($source, $options) {
            $parentId = $source->parent_id
                && Task::accessible()->whereKey($source->parent_id)->whereNull('archived_at')->exists()
                ? $source->parent_id
                : null;
            $statusId = $this->defaultStatusId();
            $skippedPeople = 0;

            $copy = DB::transaction(function () use ($source, $options, $parentId, $statusId, &$skippedPeople) {
                $title = $options['title'] ?? null;
                $copy = $this->copyTask($source, $parentId, $options, $statusId, $title ?: Str::limit('Copy of '.$source->title, 255, ''), $skippedPeople);

                if (! empty($options['include_dependencies'])) {
                    $blockerIds = $source->blockedBy()->withoutGlobalScopes()->whereNull('tasks.archived_at')->pluck('tasks.id');
                    $copy->blockedBy()->attach($blockerIds, ['created_by' => auth('api')->id()]);
                }

                $this->activityService->record($source, 'duplicated', ['copy' => ['to' => ['id' => $copy->id, 'name' => $copy->code]]]);

                return $copy;
            });

            $copy = $this->showTask($copy);
            $copy->skippedPeople = $skippedPeople;

            return $copy;
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function copyTask(Task $original, ?int $parentId, array $options, int $statusId, string $title, int &$skippedPeople): Task
    {
        $assignable = function (array $employeeIds) use (&$skippedPeople): array {
            $employeeIds = array_values(array_filter($employeeIds));
            $allowed = $employeeIds
                ? $this->assignableEmployeeQuery()->whereIn('id', $employeeIds)->pluck('id')->all()
                : [];
            $skippedPeople += count($employeeIds) - count($allowed);

            return $allowed;
        };

        $withPeople = ! empty($options['include_assignees']);
        $assigneeId = $withPeople ? ($assignable([$original->assignee_id])[0] ?? null) : null;
        $reviewerId = $withPeople ? ($assignable([$original->reviewer_id])[0] ?? null) : null;

        $copy = $this->createTaskRecord([
            'company_id' => $original->company_id,
            'parent_id' => $parentId,
            'title' => $title,
            'description' => $original->description,
            'acceptance_criteria' => $original->acceptance_criteria,
            'priority' => $original->priority,
            'estimate_minutes' => $original->estimate_minutes,
            'story_points' => $original->story_points,
            'start_date' => ! empty($options['include_dates']) ? $original->start_date : null,
            'due_date' => ! empty($options['include_dates']) ? $original->due_date : null,
            'assignee_id' => $assigneeId,
            'reviewer_id' => $reviewerId,
            'project_id' => $original->project?->acceptsTasks() ? $original->project_id : null,
            'milestone_id' => $original->project?->acceptsTasks() && $original->milestone && ! $original->milestone->isCompleted() ? $original->milestone_id : null,
            'task_status_id' => $statusId,
            'origin_type' => Task::ORIGIN_DUPLICATE,
            'origin_id' => $original->id,
        ]);

        $userId = auth('api')->id();
        if ($withPeople) {
            $copy->members()->attach($assignable($original->members()->pluck('employees.id')->all()), ['created_by' => $userId]);
        }
        if (! empty($options['include_followers'])) {
            $copy->followers()->attach($assignable($original->followers()->pluck('employees.id')->all()), ['created_by' => $userId]);
        }
        if (! empty($options['include_tags'])) {
            $copy->tags()->attach($original->tags()->pluck('task_tags.id'));
        }
        if (! empty($options['include_checklist'])) {
            $this->createChecklist($copy, $original->checklistItems()->pluck('title')->all());
        }
        $this->customFields->copyValues($original, $copy);
        $this->orgUnits->sync($copy);
        if (! empty($options['include_subtasks'])) {
            $original->children()->accessible()->whereNull('tasks.archived_at')->orderBy('tasks.id')->get()
                ->each(fn (Task $child) => $this->copyTask($child, $copy->id, $options, $statusId, $child->title, $skippedPeople));
        }

        return $copy;
    }

    public function showTask(Task $task): Task
    {
        $task->load([
            ...$this->listRelations(),
            'branch:id,name',
            'department:id,name',
            'team:id,name',
            'reviewer:id,name,code,image',
            'members:id,name,code,image',
            'followers:id,name,code,image',
            'archivedBy:id,name,image,email',
            'orgUnits' => fn ($query) => $query->with(['company:id,name', 'branch:id,name', 'department:id,name', 'team:id,name', 'employee:id,name'])
                ->orderByRaw("CASE source WHEN 'assignee' THEN 0 WHEN 'member' THEN 1 ELSE 2 END")->orderBy('id'),
            'checklistItems.completedBy:id,name,image,email',
            'blockedBy' => fn ($query) => $query->accessible()->with('status:id,name,category,color')
                ->select('tasks.id', 'tasks.code', 'tasks.title', 'tasks.task_status_id', 'tasks.archived_at', 'tasks.due_date'),
            'blocking' => fn ($query) => $query->accessible()->with('status:id,name,category,color')
                ->select('tasks.id', 'tasks.code', 'tasks.title', 'tasks.task_status_id', 'tasks.archived_at', 'tasks.due_date'),
            'children' => fn ($query) => $query->accessible()
                ->with(['status:id,name,category,color', 'assignee:id,name,code,image'])
                ->select('id', 'code', 'title', 'parent_id', 'task_status_id', 'assignee_id', 'priority', 'due_date', 'archived_at'),
        ])->loadCount([
            ...$this->progressCounts(),
            'blockedBy as all_blockers_count' => fn (Builder $q) => $q->withoutGlobalScopes(),
            'comments' => fn (Builder $q) => $q->whereNull('deleted_at'),
            'attachments' => fn (Builder $q) => $q->whereNull('deleted_at'),
        ])
            ->loadSum('timeEntries as logged_minutes', 'minutes');

        $task->allowedStatusOptions = $this->allowedStatuses($task);
        $task->customFieldValues = $this->customFields->fieldsForTask($task);
        $task->latestReview = $task->activities()->with('user:id,name,image,email')
            ->whereIn('event', self::REVIEW_EVENTS)->latest('id')->first();

        if ($task->recurrence_id) {
            $task->load('recurrence');
            $task->seriesOccurrences = Task::accessible()
                ->with('status:id,name,category,color')
                ->where('recurrence_id', $task->recurrence_id)
                ->orderByDesc('occurrence_date')
                ->limit(10)
                ->get(['tasks.id', 'tasks.code', 'tasks.title', 'tasks.task_status_id', 'tasks.occurrence_date', 'tasks.due_date', 'tasks.archived_at']);
        }

        $user = auth('api')->user();
        $task->abilities = [
            'manage' => $task->isManageableBy($user),
            'transition' => $task->isTransitionableBy($user),
            'review' => $task->isReviewableBy($user),
            'following' => $user->employee_id !== null && $task->followers->contains('id', $user->employee_id),
        ];

        return $task;
    }

    /**
     * Update the given fields only (Jira-style inline edits send one field at
     * a time). lock_version guards against overwriting someone else's change.
     */
    public function updateTask(array $data, Task $task): Task
    {
        $data = $this->normalizeIds($data);
        $user = auth('api')->user();
        $this->assertWritable($task);
        $this->assertManageable($task, $user);

        $memberIds = array_key_exists('member_ids', $data) ? array_values(array_unique($data['member_ids'] ?? [])) : null;
        $followerIds = array_key_exists('follower_ids', $data) ? array_values(array_unique($data['follower_ids'] ?? [])) : null;
        $tagNames = array_key_exists('tags', $data) ? ($data['tags'] ?? []) : null;
        $expectedVersion = (int) $data['lock_version'];
        $fields = array_intersect_key($data, array_flip(self::TRACKED_FIELDS));
        unset($fields['branch_id'], $fields['department_id'], $fields['team_id']);

        $oldAssigneeId = $task->assignee_id;
        $oldReviewerId = $task->reviewer_id;
        $addedMemberIds = $memberIds === null ? [] : array_values(array_diff($memberIds, $task->members()->pluck('employees.id')->all()));
        $newEmployeeIds = array_filter([
            array_key_exists('assignee_id', $fields) && $fields['assignee_id'] !== $task->assignee_id ? $fields['assignee_id'] : null,
            array_key_exists('reviewer_id', $fields) && $fields['reviewer_id'] !== $task->reviewer_id ? $fields['reviewer_id'] : null,
            ...$addedMemberIds,
            ...array_diff($followerIds ?? [], $task->followers()->pluck('employees.id')->all()),
        ]);
        $this->assertAssignableEmployees($newEmployeeIds);
        $this->assertReviewerIsNotAssignee(
            array_key_exists('reviewer_id', $fields) ? $fields['reviewer_id'] : $task->reviewer_id,
            array_key_exists('assignee_id', $fields) ? $fields['assignee_id'] : $task->assignee_id,
        );

        if ($memberIds !== null && in_array($fields['assignee_id'] ?? $task->assignee_id, $memberIds, true)) {
            throw ValidationException::withMessages(['member_ids' => 'The primary assignee cannot also be a supporting member.']);
        }

        DB::transaction(function () use ($task, $fields, $memberIds, $followerIds, $tagNames, $expectedVersion, $user) {
            $locked = Task::withoutGlobalScopes()->lockForUpdate()->findOrFail($task->id);
            if ($locked->lock_version !== $expectedVersion) {
                throw new ApiException('This task was changed by someone else. Reload it and try again.', 409);
            }

            if (array_key_exists('parent_id', $fields) && $fields['parent_id'] !== $locked->parent_id) {
                $this->assertValidParent($locked, $fields['parent_id']);
            }

            if (! empty($fields['project_id']) && $fields['project_id'] !== $locked->project_id) {
                $this->assertProjectAcceptsTasks($fields['project_id']);
            }

            // Moving to another project drops a milestone of the old one.
            $projectId = array_key_exists('project_id', $fields) ? $fields['project_id'] : $locked->project_id;
            if (array_key_exists('milestone_id', $fields) && $fields['milestone_id'] !== $locked->milestone_id) {
                $this->assertMilestoneFits($fields['milestone_id'], $projectId);
            } elseif ($locked->milestone_id && $projectId !== $locked->project_id) {
                $fields['milestone_id'] = null;
            }

            $task->fill($fields);
            if ($task->start_date && $task->due_date && $task->due_date->lt($task->start_date)) {
                throw ValidationException::withMessages(['due_date' => 'The due date cannot be before the start date.']);
            }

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

            if ($tagNames !== null) {
                $this->syncTags($task, $tagNames);
            }

            if (array_key_exists('assignee_id', $changes) || $memberIds !== null) {
                $this->orgUnits->sync($task);
            }
        });

        $this->notifier->peopleChanged($task->refresh(), $oldAssigneeId, $oldReviewerId, $addedMemberIds);

        return $this->showTask($task);
    }

    /**
     * Update only the given fields, keeping everything else as it is now.
     *
     * @param  array<string, mixed>  $changes
     */
    public function applyChanges(Task $task, array $changes): Task
    {
        $task->refresh();

        return $this->updateTask([...$changes, 'lock_version' => $task->lock_version], $task);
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
     * subtasks closed; cancelling and reopening need a reason. A task with a
     * reviewer is completed only through the reviewer's approval.
     */
    public function transitionTask(Task $task, array $data): Task
    {
        $this->assertWritable($task);
        if (! $task->isTransitionableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to change the status of this task.', 403);
        }

        return $this->moveTask($task, (int) $data['task_status_id'], $data['reason'] ?? null);
    }

    /**
     * The reviewer approves a task waiting for review, which completes it, or
     * sends it back to work with a note explaining what to change.
     *
     * @param  array{outcome: string, note?: string|null}  $data
     */
    public function reviewTask(Task $task, array $data): Task
    {
        $this->assertWritable($task);
        $task->loadMissing('status');

        if ($task->reviewer_id === null || auth('api')->user()->employee_id !== $task->reviewer_id) {
            throw new ApiException('Only the reviewer of this task can approve it or request changes.', 403);
        }

        if ($task->status->category !== TaskStatus::CATEGORY_REVIEW) {
            throw new ApiException('This task is not waiting for review.', 422);
        }

        $approved = $data['outcome'] === 'approved';
        $note = $data['note'] ?? null;
        if (! $approved && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Explain what needs to change.']);
        }

        $category = $approved ? TaskStatus::CATEGORY_DONE : TaskStatus::CATEGORY_IN_PROGRESS;
        $allowed = $this->allowedStatusesFrom($task->status);
        $target = $allowed->firstWhere('category', $category)
            ?? ($approved ? null : $allowed->firstWhere('category', TaskStatus::CATEGORY_TODO));
        if (! $target) {
            $label = TaskStatus::CATEGORIES[$category];
            throw new ApiException("The workflow has no {$label} status after {$task->status->name}.", 422);
        }

        return $this->moveTask($task, $target->id, $note, $approved ? 'review_approved' : 'review_changes_requested');
    }

    private function moveTask(Task $task, int $statusId, ?string $reason, ?string $reviewEvent = null): Task
    {
        $move = null;
        DB::transaction(function () use ($task, $statusId, $reason, $reviewEvent, &$move) {
            $locked = Task::withoutGlobalScopes()->with('status')->lockForUpdate()->findOrFail($task->id);
            $from = $locked->status;
            $to = TaskStatus::findOrFail($statusId);

            if (! $from->canTransitionTo($to)) {
                throw new ApiException("A task cannot move from {$from->name} to {$to->name}.", 422);
            }

            if ($to->category === TaskStatus::CATEGORY_DONE && $locked->reviewer_id && $reviewEvent !== 'review_approved') {
                throw new ApiException('This task needs its reviewer\'s approval. Move it to a review status instead.', 422);
            }

            $isClosing = $to->isClosed() && ! $from->isClosed();
            $isReopening = $from->isClosed() && ! $to->isClosed();

            if ($isClosing && $this->hasOpenSubtasks($locked)) {
                throw new ApiException('Complete or cancel all subtasks first.', 422);
            }

            if ($to->category === TaskStatus::CATEGORY_DONE && $locked->checklistItems()->where('is_completed', false)->exists()) {
                throw new ApiException('Complete all checklist items first.', 422);
            }

            if ($to->category === TaskStatus::CATEGORY_DONE && $locked->blockedBy()->withoutGlobalScopes()->open()->exists()) {
                throw new ApiException('This task is blocked by unfinished tasks.', 422);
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
                $reviewEvent !== null => $reviewEvent,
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
            $move = [$from, $to, $event];
        });

        $this->notifier->statusChanged($task->refresh(), ...$move, reason: $reason);

        if ($task->recurrence_id && $task->status()->first()?->isClosed()) {
            app(TaskRecurrenceService::class)->handleOccurrenceClosed($task->refresh());
        }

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
            $this->activityService->record($task, 'follower_added', ['employees' => ['to' => $this->describeEmployees([$user->employee_id])]]);
        }

        return $this->showTask($task);
    }

    public function unfollowTask(Task $task): Task
    {
        $user = auth('api')->user();
        if ($user->employee_id && $task->followers()->detach($user->employee_id)) {
            $this->activityService->record($task, 'follower_removed', ['employees' => ['from' => $this->describeEmployees([$user->employee_id])]]);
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

    public function getAllActiveTag(array $data): Collection
    {
        return TaskTag::query()
            ->when(! empty($data['company_id']), fn (Builder $q) => $q->where('company_id', $data['company_id']))
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where('name', 'like', '%'.TaskTag::normalizeName($data['search_data']).'%'))
            ->select('id', 'name', 'color', 'company_id')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /**
     * Employees the current user may assign: active, inside the user's
     * company/branch scope, and belonging to the task's company (or no company).
     */
    public function getAssignableEmployees(array $data): Collection
    {
        return $this->assignableEmployeeQuery()
            ->with(['company:id,name', 'department:id,name', 'team:id,name'])
            ->when(! empty($data['company_id']), fn (Builder $q) => $q->where('company_id', $data['company_id']))
            ->when(! empty($data['search_data']), fn (Builder $q) => $q->where(function (Builder $sq) use ($data) {
                $sq->where('name', 'like', '%'.$data['search_data'].'%')
                    ->orWhere('code', 'like', '%'.$data['search_data'].'%');
            }))
            ->select('id', 'name', 'code', 'image', 'company_id', 'department_id', 'team_id')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /**
     * Insert a task, give it its code and record its creation. Also used for
     * generated occurrences of recurring tasks.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createTaskRecord(array $attributes): Task
    {
        $task = Task::create($attributes);
        $task->forceFill(['code' => Task::codeFor($task->id)])->saveQuietly();
        $this->activityService->record($task, 'created', $task->origin_type !== Task::ORIGIN_MANUAL
            ? ['origin' => ['to' => ['type' => $task->origin_type, 'id' => $task->origin_id]]]
            : null);

        return $task;
    }

    /**
     * @param  array<int, string>  $titles
     */
    private function createChecklist(Task $task, array $titles): void
    {
        foreach (array_values($titles) as $index => $title) {
            $task->checklistItems()->create(['title' => $title, 'display_order' => $index + 1]);
        }
    }

    public function defaultStatusId(): int
    {
        $statusId = TaskStatus::where('is_default', true)->where('is_active', true)->value('id');
        if (! $statusId) {
            throw new ApiException('No default task status is configured.', 422);
        }

        return $statusId;
    }

    private function resolveTemplate(?int $templateId, int $companyId): ?TaskTemplate
    {
        if (! $templateId) {
            return null;
        }

        $template = TaskTemplate::active()->availableFor($companyId)->find($templateId);
        if (! $template) {
            throw new ApiException('The selected template is not available for this company.', 422);
        }

        return $template;
    }

    /**
     * Run a create operation at most once per user and request id. A retry
     * returns the record the first attempt created; a retry that arrives while
     * the first attempt is still running is rejected.
     *
     * @param  \Closure(): Task  $create
     */
    private function once(?string $requestId, string $scope, \Closure $create): Task
    {
        if (! $requestId) {
            return $create();
        }

        $key = "task-request:{$scope}:".auth('api')->id().":{$requestId}";
        if (! Cache::add($key, 0, now()->addMinutes(10))) {
            $existing = ($taskId = Cache::get($key)) ? Task::accessible()->find($taskId) : null;
            if (! $existing) {
                throw new ApiException('This request is already being processed.', 409);
            }

            return $this->showTask($existing);
        }

        try {
            $task = $create();
        } catch (\Throwable $exception) {
            Cache::forget($key);

            throw $exception;
        }

        Cache::put($key, $task->id, now()->addMinutes(10));

        return $task;
    }

    /**
     * Cast incoming ID fields to integers so comparisons with stored values are exact.
     */
    private function normalizeIds(array $data): array
    {
        foreach (['company_id', 'branch_id', 'department_id', 'team_id', 'parent_id', 'project_id', 'milestone_id', 'assignee_id', 'reviewer_id', 'template_id'] as $field) {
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

    /**
     * Active employees inside the user's company/branch scope. People from
     * several companies may work on one task when the user can reach them all.
     */
    private function assignableEmployeeQuery(): Builder
    {
        return Employee::query()->where('is_active', true);
    }

    /**
     * @param  array<int, int|string>  $employeeIds
     */
    private function assertAssignableEmployees(array $employeeIds): void
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if (! $employeeIds) {
            return;
        }

        $assignable = $this->assignableEmployeeQuery()->whereIn('id', $employeeIds)->count();
        if ($assignable !== count($employeeIds)) {
            throw new ApiException('One or more selected employees are inactive or outside your access.', 422);
        }
    }

    /**
     * A task can join a project the user can see that is still open.
     */
    private function assertProjectAcceptsTasks(int $projectId): void
    {
        $project = Project::accessible()->find($projectId);
        if (! $project) {
            throw ValidationException::withMessages(['project_id' => 'The selected project was not found.']);
        }

        if (! $project->acceptsTasks()) {
            throw ValidationException::withMessages(['project_id' => 'This project is archived or closed and cannot take new tasks.']);
        }
    }

    /**
     * A milestone must be an open milestone of the task's project.
     */
    private function assertMilestoneFits(?int $milestoneId, ?int $projectId): void
    {
        if (! $milestoneId) {
            return;
        }

        $milestone = ProjectMilestone::find($milestoneId);
        if (! $milestone || $milestone->project_id !== $projectId) {
            throw ValidationException::withMessages(['milestone_id' => 'The milestone must belong to the task\'s project.']);
        }

        if ($milestone->isCompleted()) {
            throw ValidationException::withMessages(['milestone_id' => 'This milestone is completed. Reopen it before adding tasks.']);
        }
    }

    private function assertReviewerIsNotAssignee(?int $reviewerId, ?int $assigneeId): void
    {
        if ($reviewerId !== null && $reviewerId === $assigneeId) {
            throw ValidationException::withMessages(['reviewer_id' => 'The reviewer must be someone other than the primary assignee.']);
        }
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

    private function resolveParent(?int $parentId): ?Task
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

        $parent = $this->resolveParent($parentId);
        if ($parent->company_id !== $task->company_id) {
            throw new ApiException('A subtask must belong to the same company as its parent.', 422);
        }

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
     * Changed tracked fields. References are stored with their display name so
     * the history stays readable after the referenced record changes.
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function trackedChanges(Task $task): array
    {
        $changes = [];
        foreach (self::TRACKED_FIELDS as $field) {
            if ($task->isDirty($field)) {
                $changes[$field] = [
                    'from' => $this->describeValue($field, $task->getOriginal($field)),
                    'to' => $this->describeValue($field, $task->getAttribute($field)),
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

        $model = match ($field) {
            'assignee_id', 'reviewer_id' => Employee::class,
            'branch_id' => Branch::class,
            'department_id' => Department::class,
            'team_id' => Team::class,
            'parent_id' => Task::class,
            'project_id' => Project::class,
            'milestone_id' => ProjectMilestone::class,
            default => null,
        };

        if (! $model || $value === null) {
            return $value;
        }

        $record = $model::withoutGlobalScopes()->find($value);

        return ['id' => (int) $value, 'name' => match ($model) {
            Task::class, Project::class => $record?->code,
            default => $record?->name,
        }];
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
            $this->activityService->record($task, "{$singular}_added", ['employees' => ['to' => $this->describeEmployees($attached)]]);
        }

        if ($detached) {
            $task->{$relation}()->detach($detached);
            $this->activityService->record($task, "{$singular}_removed", ['employees' => ['from' => $this->describeEmployees($detached)]]);
        }
    }

    /**
     * Find or create the company's tags for the given names.
     *
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function resolveTagIds(int $companyId, array $names): array
    {
        return collect($names)
            ->map(fn (string $name) => TaskTag::normalizeName($name))
            ->filter()
            ->unique()
            ->map(fn (string $name) => TaskTag::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $companyId, 'name' => $name],
                ['color' => TaskTag::colorFor($name)],
            )->id)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $names
     */
    private function syncTags(Task $task, array $names): void
    {
        $before = $task->tags()->pluck('name')->all();
        $task->tags()->sync($this->resolveTagIds($task->company_id, $names));
        $after = $task->tags()->pluck('name')->all();

        if ($before !== $after) {
            $this->activityService->record($task, 'tags_changed', ['tags' => ['from' => $before, 'to' => $after]]);
        }
    }

    /**
     * Statuses this task may move to from its current status.
     */
    private function allowedStatuses(Task $task): Collection
    {
        return $this->allowedStatusesFrom($task->status)
            // A reviewed task is completed by its reviewer's approval, not a plain move.
            ->reject(fn (TaskStatus $status) => $task->reviewer_id && $status->category === TaskStatus::CATEGORY_DONE)
            ->values();
    }

    /**
     * Active statuses the workflow allows after the given one, in display order.
     */
    private function allowedStatusesFrom(TaskStatus $current): Collection
    {
        $current->loadMissing('nextStatuses:id');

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
            'reviewer:id,name,code,image',
            'tags:id,name,color',
            'parent' => fn ($query) => $query->accessible()->select('id', 'code', 'title'),
            'project:id,code,name',
            'milestone:id,name,due_date,completed_at',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ];
    }

    /**
     * Counts behind subtask figures and Task::progress().
     *
     * @return array<string, \Closure>
     */
    private function progressCounts(): array
    {
        $activeChildren = fn (Builder $q) => $q->withoutGlobalScopes()->whereNull('archived_at');
        $inCategories = fn (array $categories) => fn (Builder $q) => $activeChildren($q)
            ->whereHas('status', fn (Builder $sq) => $sq->whereIn('category', $categories));

        return [
            'children as subtasks_count' => $activeChildren,
            'children as open_subtasks_count' => fn (Builder $q) => $activeChildren($q)
                ->whereHas('status', fn (Builder $sq) => $sq->whereNotIn('category', TaskStatus::CLOSED_CATEGORIES)),
            'children as eligible_subtasks_count' => fn (Builder $q) => $activeChildren($q)
                ->whereHas('status', fn (Builder $sq) => $sq->where('category', '!=', TaskStatus::CATEGORY_CANCELLED)),
            'children as done_subtasks_count' => $inCategories([TaskStatus::CATEGORY_DONE]),
            'checklistItems as checklist_items_count',
            'checklistItems as completed_checklist_items_count' => fn (Builder $q) => $q->where('is_completed', true),
            'blockedBy as open_blockers_count' => fn (Builder $q) => $q->withoutGlobalScopes()->open(),
        ];
    }
}
