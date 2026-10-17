<?php

namespace App\Services\Task;

use App\Models\Task\Task;
use App\Models\Task\TaskActivity;
use Illuminate\Pagination\LengthAwarePaginator;

final class TaskActivityService
{
    /**
     * @param  array<string, mixed>|null  $changes
     */
    public function record(Task $task, string $event, ?array $changes = null, ?string $reason = null): TaskActivity
    {
        return $task->activities()->create([
            'user_id' => auth('api')->id(),
            'event' => $event,
            'changes' => $changes ?: null,
            'reason' => $reason,
        ]);
    }

    public function getTaskActivities(Task $task, array $data): LengthAwarePaginator
    {
        return $task->activities()
            ->with('user:id,name,image,email')
            ->orderByDesc('id')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }
}
