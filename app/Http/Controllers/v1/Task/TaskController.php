<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskBulkRequest;
use App\Http\Requests\Task\TaskRequest;
use App\Http\Requests\Task\TaskReviewRequest;
use App\Http\Requests\Task\TaskTransitionRequest;
use App\Http\Resources\Task\TaskActivityResource;
use App\Http\Resources\Task\TaskResource;
use App\Http\Resources\Task\TaskStatusResource;
use App\Models\Task\Task;
use App\Services\Task\TaskBulkService;
use App\Services\Task\TaskService;
use App\Services\Workload\WorkloadService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function __construct(protected TaskService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $request->validate(['group_by' => ['nullable', Rule::in(array_keys(Task::GROUPABLE_COLUMNS))]]);
        $data = $this->service->getAllTask($request->all());
        $groups = $this->service->getTaskGroupCounts($request->all());

        return TaskResource::collection($data)->additional($groups === null ? [] : ['groups' => $groups]);
    }

    public function board(Request $request): JsonResponse
    {
        $request->validate([
            'per_column' => 'nullable|integer|min:1|max:50',
            'column_status_id' => 'nullable|integer',
            'offset' => 'nullable|integer|min:0',
        ]);
        $board = $this->service->getTaskBoard($request->all());

        return successResponse([
            'columns' => collect($board['columns'])->map(fn (array $column) => [
                'status' => new TaskStatusResource($column['status']),
                'total' => $column['total'],
                'tasks' => TaskResource::collection($column['tasks']),
            ])->values(),
            'transitions' => (object) $board['transitions'],
        ]);
    }

    public function timeline(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        if (Carbon::parse($request->input('from'))->diffInDays(Carbon::parse($request->input('to'))) > 366) {
            throw ValidationException::withMessages(['to' => 'The timeline can show at most one year at a time.']);
        }
        $timeline = $this->service->getTaskTimeline($request->all());

        return successResponse([
            'tasks' => TaskResource::collection($timeline['tasks']),
            'dependencies' => $timeline['dependencies'],
            'undated_count' => $timeline['undated_count'],
            'truncated' => $timeline['truncated'],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'company_id' => 'nullable|integer',
            'involvement' => 'nullable|in:assigned,reviewing,created,supporting,following',
        ]);

        return successResponse($this->service->getTaskSummary($filters));
    }

    public function store(TaskRequest $request): JsonResponse
    {
        $data = $this->service->storeTask($request->validated());

        return successResponse(new TaskResource($data), 'Successfully created.', 201);
    }

    public function show(Task $task): JsonResponse
    {
        $data = $this->service->showTask($task);

        return successResponse(new TaskResource($data));
    }

    public function update(TaskRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->updateTask($request->validated(), $task);

        return successResponse(new TaskResource($data), 'Successfully updated.');
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $reason = $request->validate(['reason' => 'nullable|string|max:1000'])['reason'] ?? null;
        $data = $this->service->archiveTask($task, $reason);

        return successResponse(new TaskResource($data), 'Successfully archived.');
    }

    public function bulk(TaskBulkRequest $request, TaskBulkService $bulkService): JsonResponse
    {
        $result = $bulkService->apply($request->validated());
        $succeeded = count($result['succeeded']);
        $failed = count($result['failed']);
        $message = $failed
            ? "{$succeeded} task(s) updated, {$failed} could not be changed."
            : "{$succeeded} task(s) updated.";

        return successResponse($result, $message);
    }

    public function duplicate(Request $request, Task $task): JsonResponse
    {
        $options = $request->validate([
            'title' => 'nullable|string|max:255',
            'include_subtasks' => 'boolean',
            'include_checklist' => 'boolean',
            'include_assignees' => 'boolean',
            'include_followers' => 'boolean',
            'include_tags' => 'boolean',
            'include_dates' => 'boolean',
            'include_dependencies' => 'boolean',
            'request_id' => 'nullable|string|max:64',
        ]);
        $copy = $this->service->duplicateTask($task, $options);

        $message = 'Task duplicated.';
        if ($copy->skippedPeople) {
            $who = $copy->skippedPeople === 1 ? '1 person was' : "{$copy->skippedPeople} people were";
            $message .= " {$who} not copied because they are inactive or outside your access.";
        }

        return successResponse(new TaskResource($copy), $message, 201);
    }

    public function restore(Task $task): JsonResponse
    {
        $data = $this->service->restoreTask($task);

        return successResponse(new TaskResource($data), 'Successfully restored.');
    }

    public function transition(TaskTransitionRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->transitionTask($task, $request->validated());

        return successResponse(new TaskResource($data), 'Status updated.');
    }

    public function review(TaskReviewRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->reviewTask($task, $request->validated());

        return successResponse(new TaskResource($data), $request->outcome === 'approved' ? 'Approved and completed.' : 'Sent back for changes.');
    }

    public function follow(Task $task): JsonResponse
    {
        $data = $this->service->followTask($task);

        return successResponse(new TaskResource($data), 'You are following this task.');
    }

    public function unfollow(Task $task): JsonResponse
    {
        $data = $this->service->unfollowTask($task);

        return successResponse(new TaskResource($data), 'You stopped following this task.');
    }

    public function activities(Request $request, Task $task): ResourceCollection|JsonResponse
    {
        $data = $this->service->getTaskActivities($task, $request->all());

        return TaskActivityResource::collection($data);
    }

    public function getActiveTask(Request $request): ResourceCollection|JsonResponse
    {
        $filters = $request->validate([
            'company_id' => 'nullable|integer',
            'exclude_id' => 'nullable|integer',
            'search_data' => 'nullable|string|max:255',
        ]);
        $data = $this->service->getAllActiveTask($filters);

        return TaskResource::collection($data);
    }

    public function getActiveTag(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'company_id' => 'nullable|integer',
            'search_data' => 'nullable|string|max:50',
        ]);

        return successResponse($this->service->getAllActiveTag($filters));
    }

    /**
     * With with_workload, each person also carries their load for the window
     * (this week by default) so the picker can warn before overloading them.
     */
    public function assignableEmployees(Request $request, WorkloadService $workloadService): JsonResponse
    {
        $filters = $request->validate([
            'company_id' => 'nullable|integer',
            'search_data' => 'nullable|string|max:255',
            'with_workload' => 'nullable|boolean',
            'from' => 'nullable|date_format:Y-m-d|required_with:to',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);

        $employees = $this->service->getAssignableEmployees($filters);
        $workload = collect();
        if ($request->boolean('with_workload')) {
            [$from, $to] = $workloadService->window($filters);
            $workload = $workloadService->summarize($employees, $from, $to);
        }

        $employees = $employees->map(fn ($employee) => [
            'id' => $employee->id,
            'name' => $employee->name,
            'code' => $employee->code,
            'image' => $employee->image ? asset($employee->image) : null,
            'company' => $employee->company?->only(['id', 'name']),
            'department' => $employee->department?->only(['id', 'name']),
            'team' => $employee->team?->only(['id', 'name']),
            ...($workload->has($employee->id) ? [
                'workload' => collect($workload[$employee->id])->only([
                    'capacity_minutes', 'assigned_minutes', 'available_minutes', 'load_percent', 'status',
                ]),
            ] : []),
        ]);

        return response()->json(['data' => $employees]);
    }

    public function createContext(): JsonResponse
    {
        return successResponse($this->service->createContext());
    }

    public function storeSubtask(Request $request, Task $task): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'priority' => ['nullable', 'integer', Rule::in(array_keys(Task::PRIORITIES))],
            'assignee_id' => 'nullable|integer|exists:employees,id',
            'due_date' => 'nullable|date_format:Y-m-d',
            'estimate_minutes' => 'nullable|integer|min:1|max:100000',
            'request_id' => 'nullable|string|max:64',
        ]);

        return successResponse(new TaskResource($this->service->createSubtask($task, $data)), 'Subtask created.', 201);
    }
}
