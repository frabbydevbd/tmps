<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Project\Project;
use App\Models\Project\ProjectTemplate;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reusable project structure: milestones, deliverables and tasks (with
 * first-level subtasks and checklists), dates kept as day offsets from the
 * project start. Templates carry work only, never people or money. A
 * duplicate is the same structure taken straight from a project.
 */
final class ProjectTemplateService
{
    public function __construct(
        protected ProjectService $projectService,
        protected ProjectDeliverableService $deliverables,
        protected TaskService $tasks,
    ) {}

    public function getAllTemplate(array $data): LengthAwarePaginator
    {
        return ProjectTemplate::with(['company:id,name', 'sourceProject:id,code,name', 'createdBy:id,name,image,email'])
            ->dataFilter($data)
            ->orderBy('name')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function getAllActiveTemplate(): Collection
    {
        return ProjectTemplate::active()->orderBy('name')->get();
    }

    /**
     * Snapshot an existing project as a template.
     */
    public function saveAsTemplate(Project $project, array $data): ProjectTemplate
    {
        $this->assertCompanyAllowed($data['company_id'] ?? null);

        $template = ProjectTemplate::create([
            'company_id' => $data['company_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'structure' => $this->snapshot($project),
            'source_project_id' => $project->id,
            'is_active' => true,
        ]);
        $this->projectService->record($project, 'saved_as_template', ['template' => ['to' => ['id' => $template->id, 'name' => $template->name]]]);

        return $template->load(['company:id,name', 'sourceProject:id,code,name']);
    }

    public function updateTemplate(ProjectTemplate $template, array $data): ProjectTemplate
    {
        $this->assertCompanyAllowed($template->company_id);
        if (array_key_exists('company_id', $data)) {
            $this->assertCompanyAllowed($data['company_id']);
        }
        $template->update($data);

        return $template->load(['company:id,name', 'sourceProject:id,code,name']);
    }

    public function destroyTemplate(ProjectTemplate $template): bool
    {
        $this->assertCompanyAllowed($template->company_id);
        if (Project::where('origin_type', ProjectTemplate::ORIGIN)->where('origin_id', $template->id)->exists()) {
            throw new ApiException('Projects were created from this template. Deactivate it instead.', 422);
        }

        return $template->delete();
    }

    /**
     * @param  array{template_id: int, name: string, planned_start_date?: string|null, manager_id?: int|null, member_ids?: array<int, int>, request_id?: string|null}  $data
     */
    public function createFromTemplate(array $data): Project
    {
        $template = ProjectTemplate::active()->find($data['template_id']);
        if (! $template) {
            throw new ApiException('The selected template is not available.', 422);
        }

        return $this->once($data['request_id'] ?? null, "template:{$template->id}", fn () => $this->instantiate(
            $template->structure,
            $data,
            ['origin_type' => ProjectTemplate::ORIGIN, 'origin_id' => $template->id, 'description' => $template->description],
            withTasks: true,
        ));
    }

    /**
     * Copy a project's plan into a new project that starts in Planning.
     *
     * @param  array{name: string, planned_start_date?: string|null, include_members?: bool, include_milestones?: bool, include_tasks?: bool, request_id?: string|null}  $options
     */
    public function duplicate(Project $source, array $options): Project
    {
        $structure = $this->snapshot($source);
        if (empty($options['include_milestones'])) {
            $structure['milestones'] = [];
            $structure['deliverables'] = [];
        }
        $data = [
            ...$options,
            'manager_id' => $options['manager_id'] ?? null,
            'member_ids' => ! empty($options['include_members']) ? $source->members()->where('employees.is_active', true)->pluck('employees.id')->all() : [],
        ];

        return $this->once($options['request_id'] ?? null, "duplicate:{$source->id}", function () use ($source, $structure, $data, $options) {
            $copy = $this->instantiate($structure, $data, [
                'origin_type' => Project::ORIGIN_DUPLICATE,
                'origin_id' => $source->id,
                'description' => $source->description,
            ], withTasks: ! empty($options['include_tasks']));
            $this->projectService->record($source, 'duplicated', ['copy' => ['to' => ['id' => $copy->id, 'name' => $copy->code]]]);

            return $copy;
        });
    }

    /**
     * The plan of a project, dates as offsets from its planned start (or its
     * creation day). Archived and cancelled tasks are left out.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Project $project): array
    {
        $start = CarbonImmutable::parse($project->planned_start_date ?? $project->created_at)->startOfDay();
        $offset = fn ($date) => $date ? (int) $start->diffInDays(CarbonImmutable::parse($date)->startOfDay(), false) : null;

        $milestones = $project->milestones()->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id')->get();
        $keys = $milestones->mapWithKeys(fn ($milestone, $index) => [$milestone->id => 'm'.($index + 1)]);

        $cancelledIds = TaskStatus::where('category', TaskStatus::CATEGORY_CANCELLED)->pluck('id');
        $taskQuery = fn () => Task::withoutGlobalScopes()->whereNull('archived_at')->whereNotIn('task_status_id', $cancelledIds);
        $tasks = $taskQuery()->where('project_id', $project->id)->whereNull('parent_id')
            ->with(['checklistItems:id,task_id,title,display_order', 'children' => fn ($query) => $query->whereNull('archived_at')->whereNotIn('task_status_id', $cancelledIds)->orderBy('id')])
            ->orderBy('id')
            ->get();

        return [
            'duration_days' => $project->planned_start_date && $project->planned_end_date ? $offset($project->planned_end_date) : null,
            'milestones' => $milestones->map(fn ($milestone) => [
                'key' => $keys[$milestone->id],
                'name' => $milestone->name,
                'description' => $milestone->description,
                'offset_days' => $offset($milestone->due_date),
            ])->values()->all(),
            'deliverables' => $project->deliverables()->orderBy('id')->get()->map(fn ($deliverable) => [
                'name' => $deliverable->name,
                'description' => $deliverable->description,
                'milestone_key' => $deliverable->milestone_id ? ($keys[$deliverable->milestone_id] ?? null) : null,
                'offset_days' => $offset($deliverable->due_date),
            ])->values()->all(),
            'tasks' => $tasks->map(fn (Task $task) => [
                'title' => $task->title,
                'description' => $task->description,
                'acceptance_criteria' => $task->acceptance_criteria,
                'priority' => $task->priority,
                'estimate_minutes' => $task->estimate_minutes,
                'story_points' => $task->story_points,
                'milestone_key' => $task->milestone_id ? ($keys[$task->milestone_id] ?? null) : null,
                'start_offset' => $offset($task->start_date),
                'due_offset' => $offset($task->due_date),
                'checklist' => $task->checklistItems->pluck('title')->values()->all(),
                'subtasks' => $task->children->map(fn (Task $child) => [
                    'title' => $child->title,
                    'priority' => $child->priority,
                    'estimate_minutes' => $child->estimate_minutes,
                    'due_offset' => $offset($child->due_date),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Build a new project from a structure, all or nothing.
     *
     * @param  array<string, mixed>  $structure
     * @param  array<string, mixed>  $data  name, planned_start_date, manager_id, member_ids
     * @param  array<string, mixed>  $origin
     */
    private function instantiate(array $structure, array $data, array $origin, bool $withTasks): Project
    {
        $start = CarbonImmutable::parse($data['planned_start_date'] ?? today())->startOfDay();
        $date = fn (?int $days) => $days === null ? null : $start->addDays($days)->toDateString();

        return DB::transaction(function () use ($structure, $data, $origin, $withTasks, $start, $date) {
            $project = $this->projectService->storeProject([
                'name' => $data['name'],
                'description' => $origin['description'] ?? null,
                'manager_id' => $data['manager_id'] ?? null,
                'member_ids' => $data['member_ids'] ?? [],
                'planned_start_date' => $start->toDateString(),
                'planned_end_date' => $date($structure['duration_days'] ?? null),
            ]);
            $project->forceFill(['origin_type' => $origin['origin_type'], 'origin_id' => $origin['origin_id']])->saveQuietly();

            $milestoneIds = [];
            foreach ($structure['milestones'] ?? [] as $milestone) {
                $milestoneIds[$milestone['key']] = $project->milestones()->create([
                    'name' => $milestone['name'],
                    'description' => $milestone['description'] ?? null,
                    'due_date' => $date($milestone['offset_days'] ?? null),
                ])->id;
            }

            foreach ($structure['deliverables'] ?? [] as $deliverable) {
                $this->deliverables->storeDeliverable($project, [
                    'name' => $deliverable['name'],
                    'description' => $deliverable['description'] ?? null,
                    'milestone_id' => $milestoneIds[$deliverable['milestone_key'] ?? ''] ?? null,
                    'due_date' => $date($deliverable['offset_days'] ?? null),
                ]);
            }

            if ($withTasks) {
                foreach ($structure['tasks'] ?? [] as $task) {
                    $this->tasks->storeTask(array_filter([
                        'title' => $task['title'],
                        'description' => $task['description'] ?? null,
                        'acceptance_criteria' => $task['acceptance_criteria'] ?? null,
                        'priority' => $task['priority'] ?? Task::PRIORITY_MEDIUM,
                        'estimate_minutes' => $task['estimate_minutes'] ?? null,
                        'story_points' => $task['story_points'] ?? null,
                        'project_id' => $project->id,
                        'milestone_id' => $milestoneIds[$task['milestone_key'] ?? ''] ?? null,
                        'start_date' => $date($task['start_offset'] ?? null),
                        'due_date' => $date($task['due_offset'] ?? null),
                        'checklist' => $task['checklist'] ?? [],
                        'subtasks' => collect($task['subtasks'] ?? [])->map(fn (array $subtask) => array_filter([
                            'title' => $subtask['title'],
                            'priority' => $subtask['priority'] ?? null,
                            'estimate_minutes' => $subtask['estimate_minutes'] ?? null,
                            'due_date' => $date($subtask['due_offset'] ?? null),
                        ], fn ($value) => $value !== null))->all(),
                    ], fn ($value) => $value !== null));
                }
            }

            return $this->projectService->showProject($project->refresh());
        });
    }

    /**
     * Run a create at most once per user and request id; a retry gets the
     * project the first attempt made.
     *
     * @param  \Closure(): Project  $create
     */
    private function once(?string $requestId, string $scope, \Closure $create): Project
    {
        if (! $requestId) {
            return $create();
        }

        $key = "project-request:{$scope}:".auth('api')->id().":{$requestId}";
        if (! Cache::add($key, 0, now()->addMinutes(10))) {
            $existing = ($projectId = Cache::get($key)) ? Project::accessible()->find($projectId) : null;
            if (! $existing) {
                throw new ApiException('This request is already being processed.', 409);
            }

            return $this->projectService->showProject($existing);
        }

        try {
            $project = $create();
        } catch (\Throwable $exception) {
            Cache::forget($key);

            throw $exception;
        }

        Cache::put($key, $project->id, now()->addMinutes(10));

        return $project;
    }

    private function assertCompanyAllowed(?int $companyId): void
    {
        $user = auth('api')->user();
        if ($companyId === null) {
            if (! $user->check('all.company.access')) {
                throw new ApiException('Only users with access to all companies can manage templates shared by every company.', 403);
            }

            return;
        }

        isCompanyAccessible($companyId, $user);
    }
}
