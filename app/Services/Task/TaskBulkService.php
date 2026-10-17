<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\Task\TaskTag;

/**
 * Applies one action to many tasks. Each task goes through the normal
 * single-task rules in its own transaction, and the result lists which
 * tasks succeeded and why the others failed.
 */
final class TaskBulkService
{
    public const ACTIONS = ['status', 'priority', 'assignee', 'due_date', 'add_tags', 'remove_tags', 'archive', 'restore'];

    public function __construct(protected TaskService $tasks) {}

    /**
     * @return array{succeeded: array<int, int>, failed: array<int, array{id: int, code: string|null, message: string}>}
     */
    public function apply(array $data): array
    {
        $user = auth('api')->user();
        if (in_array($data['action'], ['archive', 'restore'], true) && ! $user->check('task.destroy')) {
            throw new ApiException('You are not allowed to archive or restore tasks.', 403);
        }

        $ids = array_map('intval', $data['task_ids']);
        $tasks = Task::accessible()->whereIn('tasks.id', $ids)->get()->keyBy('id');
        $result = ['succeeded' => [], 'failed' => []];

        foreach ($ids as $id) {
            $task = $tasks->get($id);
            if (! $task) {
                $result['failed'][] = ['id' => $id, 'code' => null, 'message' => 'Task not found.'];

                continue;
            }

            try {
                $this->applyTo($task, $data);
                $result['succeeded'][] = $id;
            } catch (ApiException $exception) {
                $result['failed'][] = ['id' => $id, 'code' => $task->code, 'message' => $exception->getMessage()];
            }
        }

        return $result;
    }

    private function applyTo(Task $task, array $data): void
    {
        $reason = $data['reason'] ?? null;

        match ($data['action']) {
            'status' => $this->tasks->transitionTask($task, ['task_status_id' => $data['task_status_id'], 'reason' => $reason]),
            'priority' => $this->tasks->applyChanges($task, ['priority' => (int) $data['priority']]),
            'assignee' => $this->tasks->applyChanges($task, ['assignee_id' => $data['assignee_id'] ?? null]),
            'due_date' => $this->changeDueDate($task, $data['due_date'] ?? null),
            'add_tags' => $this->tasks->applyChanges($task, ['tags' => [...$this->tagNames($task), ...$data['tags']]]),
            'remove_tags' => $this->tasks->applyChanges($task, ['tags' => array_diff(
                $this->tagNames($task),
                array_map(fn ($tag) => TaskTag::normalizeName((string) $tag), $data['tags']),
            )]),
            'archive' => $this->tasks->archiveTask($task, $reason),
            'restore' => $this->tasks->restoreTask($task),
        };
    }

    private function changeDueDate(Task $task, ?string $dueDate): void
    {
        if ($dueDate && $task->start_date && $dueDate < $task->start_date->toDateString()) {
            throw new ApiException('The due date cannot be before the start date.', 422);
        }

        $this->tasks->applyChanges($task, ['due_date' => $dueDate]);
    }

    /**
     * @return array<int, string>
     */
    private function tagNames(Task $task): array
    {
        return $task->tags()->pluck('name')->all();
    }
}
