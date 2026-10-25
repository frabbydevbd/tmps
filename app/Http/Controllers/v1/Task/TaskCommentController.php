<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskCommentRequest;
use App\Http\Resources\Task\TaskCommentResource;
use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use App\Services\Task\TaskCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TaskCommentController extends Controller
{
    public function __construct(protected TaskCommentService $service) {}

    public function index(Request $request, Task $task): ResourceCollection|JsonResponse
    {
        $request->validate(['paginate' => 'nullable|integer|min:1|max:100']);
        $data = $this->service->getAllComment($task, $request->all());

        return TaskCommentResource::collection($data);
    }

    public function store(TaskCommentRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->storeComment($task, $request->validated());

        return successResponse(new TaskCommentResource($data), 'Comment added.', 201);
    }

    public function update(TaskCommentRequest $request, Task $task, TaskComment $comment): JsonResponse
    {
        $data = $this->service->updateComment($task, $comment, $request->validated());

        return successResponse(new TaskCommentResource($data), 'Comment updated.');
    }

    public function destroy(Task $task, TaskComment $comment): JsonResponse
    {
        $data = $this->service->destroyComment($task, $comment);

        return successResponse(new TaskCommentResource($data), 'Comment deleted.');
    }
}
