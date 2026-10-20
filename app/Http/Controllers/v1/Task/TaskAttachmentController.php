<?php

namespace App\Http\Controllers\v1\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskAttachmentRequest;
use App\Http\Resources\Task\TaskAttachmentResource;
use App\Models\Task\Task;
use App\Models\Task\TaskAttachment;
use App\Services\Task\TaskAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskAttachmentController extends Controller
{
    public function __construct(protected TaskAttachmentService $service) {}

    public function index(Task $task): JsonResponse
    {
        $data = $this->service->getAllAttachment($task);

        return successResponse(TaskAttachmentResource::collection($data));
    }

    public function store(TaskAttachmentRequest $request, Task $task): JsonResponse
    {
        $data = $this->service->storeAttachment($task, $request->file('file'));

        return successResponse(new TaskAttachmentResource($data), 'File attached.', 201);
    }

    public function download(Request $request, Task $task, TaskAttachment $attachment): StreamedResponse
    {
        return $this->service->download($attachment, $request->boolean('inline'));
    }

    public function destroy(Task $task, TaskAttachment $attachment): JsonResponse
    {
        $data = $this->service->destroyAttachment($task, $attachment);

        return successResponse(new TaskAttachmentResource($data), 'File removed.');
    }
}
