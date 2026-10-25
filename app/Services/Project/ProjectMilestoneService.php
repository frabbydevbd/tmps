<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskActivity;
use App\Models\Task\TaskStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Milestones are checkpoints inside a project. Anyone who can see the project
 * sees them; its managers add, change, complete and remove them.
 */
final class ProjectMilestoneService
{
    private const TRACKED_FIELDS = ['name', 'description', 'due_date'];

    public function __construct(protected ProjectService $projectService) {}

    /**
     * Milestones by target date (undated ones last), each with its task figures.
     */
    public function getAllMilestone(Project $project): Collection
    {
        $milestones = $project->milestones()
            ->with('completedBy:id,name,image,email')
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $stats = $this->taskStats($milestones->pluck('id')->all());
        $milestones->each(fn (ProjectMilestone $milestone) => $milestone->taskStats = $stats[$milestone->id]);

        return $milestones;
    }

    /**
     * Open milestones a task of the project can join, for pickers.
     */
    public function getAllActiveMilestone(array $data): Collection
    {
        $project = Project::accessible()->find($data['project_id']);
        if (! $project) {
            return collect();
        }

        return $project->milestones()
            ->whereNull('completed_at')
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['id', 'project_id', 'name', 'due_date']);
    }

    public function storeMilestone(Project $project, array $data): ProjectMilestone
    {
        $this->assertChangeable($project);

        $milestone = DB::transaction(function () use ($project, $data) {
            $milestone = $project->milestones()->create(array_intersect_key($data, array_flip(self::TRACKED_FIELDS)));
            $this->projectService->record($project, 'milestone_added', ['milestone' => ['to' => $this->describe($milestone)]]);

            return $milestone;
        });

        return $this->showMilestone($milestone);
    }

    /**
     * Completing needs every task of the milestone closed. Reopening is allowed.
     */
    public function updateMilestone(Project $project, ProjectMilestone $milestone, array $data): ProjectMilestone
    {
        $this->assertChangeable($project);

        DB::transaction(function () use ($project, $milestone, $data) {
            $milestone->fill(array_intersect_key($data, array_flip(self::TRACKED_FIELDS)));
            $changes = [];
            foreach (self::TRACKED_FIELDS as $field) {
                if ($milestone->isDirty($field)) {
                    $changes[$field] = ['from' => $this->plain($milestone->getOriginal($field)), 'to' => $this->plain($milestone->getAttribute($field))];
                }
            }
            if ($changes) {
                $changes['milestone'] = ['to' => $this->describe($milestone)];
                $this->projectService->record($project, 'milestone_updated', $changes);
            }

            if (array_key_exists('is_completed', $data) && (bool) $data['is_completed'] !== $milestone->isCompleted()) {
                if ($data['is_completed']) {
                    $open = $milestone->tasks()->withoutGlobalScopes()->open()->count();
                    if ($open > 0) {
                        throw new ApiException("Close or move the {$open} open task".($open === 1 ? '' : 's').' of this milestone first.', 422);
                    }
                    $pending = $milestone->deliverables()->where('status', '!=', ProjectDeliverable::STATUS_ACCEPTED)->count();
                    if ($pending > 0) {
                        throw new ApiException("{$pending} deliverable".($pending === 1 ? ' is' : 's are').' not accepted yet.', 422);
                    }
                    $milestone->forceFill(['completed_at' => now(), 'completed_by' => auth('api')->id()]);
                } else {
                    $milestone->forceFill(['completed_at' => null, 'completed_by' => null]);
                }
                $this->projectService->record($project, $data['is_completed'] ? 'milestone_completed' : 'milestone_reopened', [
                    'milestone' => ['to' => $this->describe($milestone)],
                ]);
            }

            $milestone->save();
        });

        return $this->showMilestone($milestone->refresh());
    }

    /**
     * Removing a milestone keeps its tasks in the project and records the
     * unlink on each task so their history stays complete.
     */
    public function destroyMilestone(Project $project, ProjectMilestone $milestone): ProjectMilestone
    {
        $this->assertChangeable($project);

        DB::transaction(function () use ($project, $milestone) {
            $taskIds = $milestone->tasks()->withoutGlobalScopes()->pluck('id');
            $userId = auth('api')->id();
            $now = now();
            TaskActivity::insert($taskIds->map(fn (int $taskId) => [
                'task_id' => $taskId,
                'user_id' => $userId,
                'event' => 'updated',
                'changes' => json_encode(['milestone_id' => ['from' => $this->describe($milestone), 'to' => null]]),
                'reason' => 'The milestone was removed.',
                'created_at' => $now,
            ])->all());
            Task::withoutGlobalScopes()->whereIn('id', $taskIds)->update(['milestone_id' => null]);

            $this->projectService->record($project, 'milestone_removed', [
                'milestone' => ['from' => $this->describe($milestone)],
                'tasks_unlinked' => ['to' => $taskIds->count()],
            ]);
            $milestone->delete();
        });

        return $milestone;
    }

    public function showMilestone(ProjectMilestone $milestone): ProjectMilestone
    {
        $milestone->load('completedBy:id,name,image,email');
        $milestone->taskStats = $this->taskStats([$milestone->id])[$milestone->id];

        return $milestone;
    }

    /**
     * Same rules as project progress: archived tasks are left out and progress
     * is done / (all - cancelled).
     *
     * @param  array<int, int>  $milestoneIds
     * @return array<int, array<string, int|null>>
     */
    public function taskStats(array $milestoneIds): array
    {
        $open = array_diff(array_keys(TaskStatus::CATEGORIES), TaskStatus::CLOSED_CATEGORIES);
        $rows = $milestoneIds ? DB::table('tasks')
            ->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')
            ->whereIn('tasks.milestone_id', $milestoneIds)
            ->whereNull('tasks.archived_at')
            ->groupBy('tasks.milestone_id')
            ->select('tasks.milestone_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN task_statuses.category = 'done' THEN 1 ELSE 0 END) as done")
            ->selectRaw("SUM(CASE WHEN task_statuses.category = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw('SUM(CASE WHEN task_statuses.category IN ('.implode(',', array_fill(0, count($open), '?')).') AND tasks.due_date < ? THEN 1 ELSE 0 END) as overdue', [...array_values($open), now()->toDateString()])
            ->get()
            ->keyBy('milestone_id') : collect();

        return collect($milestoneIds)->mapWithKeys(function (int $id) use ($rows) {
            $row = $rows->get($id);
            $total = (int) ($row->total ?? 0);
            $done = (int) ($row->done ?? 0);
            $cancelled = (int) ($row->cancelled ?? 0);
            $eligible = $total - $cancelled;

            return [$id => [
                'total' => $total,
                'open' => $total - $done - $cancelled,
                'done' => $done,
                'cancelled' => $cancelled,
                'overdue' => (int) ($row->overdue ?? 0),
                'percent' => $eligible > 0 ? (int) floor($done * 100 / $eligible) : null,
            ]];
        })->all();
    }

    private function assertChangeable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new ApiException('Restore this project before changing it.', 422);
        }

        if (! $project->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this project.', 403);
        }
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(ProjectMilestone $milestone): array
    {
        return ['id' => $milestone->id, 'name' => $milestone->name];
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
    }
}
