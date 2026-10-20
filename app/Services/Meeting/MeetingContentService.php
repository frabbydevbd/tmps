<?php

namespace App\Services\Meeting;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What happens in a meeting: the agenda and the action items that come out
 * of it, which can be turned into tasks.
 */
final class MeetingContentService
{
    public const TASK_ORIGIN = 'meeting';

    public function __construct(
        private readonly MeetingService $meetings,
        private readonly TaskService $tasks,
    ) {}

    /**
     * Replace the agenda with the given ordered items. Items with an id keep
     * it. Every change is kept as a numbered version; passing base_version
     * refuses the save when someone else saved a newer agenda meanwhile.
     *
     * @param  array<int, array{id?: int, title: string, description?: ?string, owner_id?: ?int, duration_minutes?: ?int}>  $items
     */
    public function saveAgenda(Meeting $meeting, array $items, ?int $baseVersion = null, ?string $note = null): Meeting
    {
        $this->assertWritable($meeting);
        MeetingMinutesService::assertEditable($meeting);
        // Validated nested arrays can come back out of key order; the keys are the positions.
        ksort($items);
        $this->assertAssignable(array_filter(array_column($items, 'owner_id')), $meeting);

        DB::transaction(function () use ($meeting, $items, $baseVersion, $note) {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->first();
            if ($baseVersion !== null && $locked->agenda_version !== $baseVersion) {
                throw new ApiException('Someone else changed the agenda. Reload it and try again.', 409);
            }

            $snapshotBefore = $this->agendaSnapshot($meeting);
            if ($locked->agenda_version === 0 && $snapshotBefore) {
                // The agenda predates version history: keep it as version 1 first.
                $this->storeAgendaVersion($meeting, 1, $snapshotBefore, null, 'Agenda before version history');
                $locked->agenda_version = 1;
            }
            $before = $meeting->agendaItems()->pluck('title')->all();
            $keptIds = [];
            foreach (array_values($items) as $position => $item) {
                $attributes = [
                    'position' => $position,
                    'title' => $item['title'],
                    'description' => $item['description'] ?? null,
                    'owner_id' => $item['owner_id'] ?? null,
                    'duration_minutes' => $item['duration_minutes'] ?? null,
                ];
                $existing = isset($item['id']) ? $meeting->agendaItems()->whereKey($item['id'])->first() : null;
                if ($existing) {
                    $existing->update($attributes);
                    $keptIds[] = $existing->id;
                } else {
                    $keptIds[] = $meeting->agendaItems()->create($attributes)->id;
                }
            }
            $meeting->agendaItems()->whereNotIn('id', $keptIds)->delete();

            $snapshotAfter = $this->agendaSnapshot($meeting);
            if ($snapshotAfter !== $snapshotBefore) {
                $version = $locked->agenda_version + 1;
                $this->storeAgendaVersion($meeting, $version, $snapshotAfter, $this->agendaSummary($snapshotBefore, $snapshotAfter), $note);
                Meeting::query()->whereKey($meeting->id)->update(['agenda_version' => $version]);

                $after = array_column($items, 'title');
                $this->meetings->record($meeting, 'agenda_updated', [
                    'agenda' => ['from' => $before, 'to' => $after],
                    'version' => ['to' => $version],
                ], $note);
            } elseif ($locked->agenda_version !== $meeting->agenda_version) {
                Meeting::query()->whereKey($meeting->id)->update(['agenda_version' => $locked->agenda_version]);
            }
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Saved agendas, newest first.
     */
    public function getAgendaVersions(Meeting $meeting): Collection
    {
        return $meeting->agendaVersions()->with('createdBy:id,name,image,email')->orderByDesc('version')->get();
    }

    /**
     * Make an older agenda the current one, as a new version. Owners who can
     * no longer be assigned are left off.
     */
    public function restoreAgendaVersion(Meeting $meeting, int $version): Meeting
    {
        $saved = $meeting->agendaVersions()->where('version', $version)->first();
        if (! $saved) {
            throw new ApiException('Data not found.', 404);
        }

        $participants = $meeting->participants()->pluck('employee_id')->all();
        $ownerIds = array_filter(array_map(fn (array $item) => $item['owner']['id'] ?? null, $saved->items));
        $assignable = Employee::query()->where('is_active', true)->whereIn('id', $ownerIds ?: [0])->pluck('id')->all();
        $items = array_map(function (array $item) use ($participants, $assignable) {
            $ownerId = $item['owner']['id'] ?? null;

            return [
                'title' => $item['title'],
                'description' => $item['description'] ?? null,
                'owner_id' => $ownerId && (in_array($ownerId, $participants, true) || in_array($ownerId, $assignable, true)) ? $ownerId : null,
                'duration_minutes' => $item['duration_minutes'] ?? null,
            ];
        }, $saved->items);

        return $this->saveAgenda($meeting, $items, null, "Restored version {$version}");
    }

    /**
     * The current agenda as plain data, with owner names as they are now.
     *
     * @return array<int, array{id: int, title: string, description: ?string, owner: ?array{id: int, name: ?string}, duration_minutes: ?int}>
     */
    private function agendaSnapshot(Meeting $meeting): array
    {
        return $meeting->agendaItems()->with('owner:id,name')->get()->map(fn ($item) => [
            'id' => $item->id,
            'title' => $item->title,
            'description' => $item->description,
            'owner' => $item->owner ? ['id' => $item->owner->id, 'name' => $item->owner->name] : null,
            'duration_minutes' => $item->duration_minutes,
        ])->all();
    }

    /**
     * What changed between two snapshots: items added, removed and edited,
     * and whether the kept items changed order.
     *
     * @return array{added: int, removed: int, changed: int, reordered: bool}
     */
    private function agendaSummary(array $before, array $after): array
    {
        $beforeById = collect($before)->keyBy('id');
        $afterIds = array_column($after, 'id');
        $kept = array_values(array_filter($afterIds, fn ($id) => $beforeById->has($id)));
        $keptBefore = array_values(array_filter(array_column($before, 'id'), fn ($id) => in_array($id, $afterIds, true)));

        return [
            'added' => count($after) - count($kept),
            'removed' => count($before) - count($kept),
            'changed' => collect($after)->filter(fn ($item) => $beforeById->has($item['id']) && $beforeById[$item['id']] != $item)->count(),
            'reordered' => $kept !== $keptBefore,
        ];
    }

    private function storeAgendaVersion(Meeting $meeting, int $version, array $snapshot, ?array $summary, ?string $note): void
    {
        $meeting->agendaVersions()->create([
            'version' => $version,
            'items' => array_map(fn (array $item) => array_diff_key($item, ['id' => true]), $snapshot),
            'total_minutes' => (int) array_sum(array_column($snapshot, 'duration_minutes')),
            'summary' => $summary,
            'note' => $note,
            'created_by' => auth('api')->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array{title: string, assignee_id?: ?int, due_date?: ?string}  $data
     */
    public function storeActionItem(Meeting $meeting, array $data): Meeting
    {
        $this->assertWritable($meeting);
        MeetingMinutesService::assertEditable($meeting);
        $this->assertAssignable(array_filter([$data['assignee_id'] ?? null]), $meeting);

        DB::transaction(function () use ($meeting, $data) {
            $item = $meeting->actionItems()->create([
                'title' => $data['title'],
                'assignee_id' => $data['assignee_id'] ?? null,
                'due_date' => $data['due_date'] ?? null,
            ]);
            $this->meetings->record($meeting, 'action_added', ['action_item' => ['to' => $item->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Converted items follow their task and can no longer be edited here.
     */
    public function updateActionItem(Meeting $meeting, MeetingActionItem $item, array $data): Meeting
    {
        $this->assertWritable($meeting);
        MeetingMinutesService::assertEditable($meeting);
        $this->assertOpenItem($item);
        if (array_key_exists('assignee_id', $data) && $data['assignee_id'] !== $item->assignee_id) {
            $this->assertAssignable(array_filter([$data['assignee_id']]), $meeting);
        }

        $item->update(array_intersect_key($data, array_flip(['title', 'assignee_id', 'due_date'])));

        return $this->meetings->showMeeting($meeting->refresh());
    }

    public function destroyActionItem(Meeting $meeting, MeetingActionItem $item): Meeting
    {
        $this->assertWritable($meeting);
        MeetingMinutesService::assertEditable($meeting);
        $this->assertOpenItem($item);

        DB::transaction(function () use ($meeting, $item) {
            $item->delete();
            $this->meetings->record($meeting, 'action_removed', ['action_item' => ['from' => $item->title]]);
        });

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Create a task from an action item, once. The task goes into the chosen
     * project (project_id, null for none), otherwise the meeting's project
     * when it still takes tasks, and follows every task rule.
     *
     * @param  array{title?: string, assignee_id?: ?int, due_date?: ?string, priority?: ?int, project_id?: ?int}  $data
     */
    public function convertActionItem(Meeting $meeting, MeetingActionItem $item, array $data): Meeting
    {
        $this->assertCanConvert($meeting);
        $projectId = $this->taskProjectId($meeting, $data);

        DB::transaction(fn () => $this->convertItem($meeting, $item, $data, $projectId));

        return $this->meetings->showMeeting($meeting->refresh());
    }

    /**
     * Turn every open action item into a task with its own owner and due
     * date. Each item is converted on its own, so one that breaks a task rule
     * (for example an owner outside the user's scope) does not stop the rest.
     *
     * @param  array{project_id?: ?int}  $data
     * @return array{meeting: Meeting, converted: int, failed: array<int, array{id: int, title: string, message: string}>}
     */
    public function convertAllActionItems(Meeting $meeting, array $data): array
    {
        $this->assertCanConvert($meeting);
        $projectId = $this->taskProjectId($meeting, $data);

        $converted = 0;
        $failed = [];
        foreach ($meeting->actionItems()->whereNull('task_id')->orderBy('id')->get() as $item) {
            try {
                DB::transaction(fn () => $this->convertItem($meeting, $item, [], $projectId));
                $converted++;
            } catch (ApiException|ValidationException $exception) {
                $failed[] = [
                    'id' => $item->id,
                    'title' => $item->title,
                    'message' => $exception instanceof ValidationException
                        ? collect($exception->errors())->flatten()->first()
                        : $exception->getMessage(),
                ];
            }
        }

        if ($converted === 0 && $failed === []) {
            throw new ApiException('There are no open action items to turn into tasks.', 422);
        }

        return ['meeting' => $this->meetings->showMeeting($meeting->refresh()), 'converted' => $converted, 'failed' => $failed];
    }

    /**
     * Must run inside a transaction: locks the item so it becomes one task only.
     */
    private function convertItem(Meeting $meeting, MeetingActionItem $item, array $data, ?int $projectId): Task
    {
        $item = MeetingActionItem::lockForUpdate()->findOrFail($item->id);
        $this->assertOpenItem($item);

        $task = $this->tasks->storeTask(array_filter([
            'title' => $data['title'] ?? $item->title,
            'description' => "From meeting {$meeting->code} · {$meeting->title} on ".CarbonImmutable::instance($meeting->starts_at)->setTimezone($meeting->timezone)->format('j M Y').'.',
            'assignee_id' => array_key_exists('assignee_id', $data) ? $data['assignee_id'] : $item->assignee_id,
            'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $item->due_date?->toDateString(),
            'priority' => $data['priority'] ?? null,
            'project_id' => $projectId,
        ], fn ($value) => $value !== null));

        Task::withoutGlobalScopes()->whereKey($task->id)->update(['origin_type' => self::TASK_ORIGIN, 'origin_id' => $meeting->id]);
        $item->update(['task_id' => $task->id, 'converted_at' => now()]);
        $this->meetings->record($meeting, 'action_converted', ['action_item' => ['to' => $item->title, 'task' => ['id' => $task->id, 'code' => $task->code]]]);

        return $task;
    }

    private function assertCanConvert(Meeting $meeting): void
    {
        $this->assertWritable($meeting);
        if (! auth('api')->user()->check('task.create')) {
            throw new ApiException('You need permission to create tasks to convert action items.', 403);
        }
    }

    /**
     * The project new tasks go into: the one asked for (null for none), or by
     * default the meeting's project while it still takes tasks.
     */
    private function taskProjectId(Meeting $meeting, array $data): ?int
    {
        if (! array_key_exists('project_id', $data)) {
            $project = $meeting->project_id ? Project::accessible()->find($meeting->project_id) : null;

            return $project?->acceptsTasks() ? $project->id : null;
        }
        if ($data['project_id'] === null) {
            return null;
        }

        $project = Project::accessible()->find($data['project_id']);
        if (! $project) {
            throw new ApiException('The selected project was not found.', 422);
        }
        if (! $project->acceptsTasks()) {
            throw new ApiException("{$project->name} is not taking new tasks.", 422);
        }

        return $project->id;
    }

    private function assertWritable(Meeting $meeting): void
    {
        if (! $meeting->isManageableBy(auth('api')->user())) {
            throw new ApiException('Only the organizer, chair or a meeting admin can change this meeting.', 403);
        }
        if ($meeting->isCancelled()) {
            throw new ApiException('This meeting is cancelled.', 422);
        }
    }

    private function assertOpenItem(MeetingActionItem $item): void
    {
        if ($item->isConverted()) {
            throw new ApiException('This action item is already a task. Change the task instead.', 422);
        }
    }

    /**
     * Owners and assignees are active people the user can reach, or people already in the meeting.
     *
     * @param  array<int, int|string>  $employeeIds
     */
    private function assertAssignable(array $employeeIds, Meeting $meeting): void
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        $outside = array_diff($employeeIds, $meeting->participants()->pluck('employee_id')->all());
        if ($outside && Employee::query()->where('is_active', true)->whereIn('id', $outside)->count() !== count($outside)) {
            throw new ApiException('One or more selected people are inactive or outside your access.', 422);
        }
    }
}
