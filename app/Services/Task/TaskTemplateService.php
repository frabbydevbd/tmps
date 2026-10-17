<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Task\Task;
use App\Models\Task\TaskTag;
use App\Models\Task\TaskTemplate;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class TaskTemplateService
{
    public function getAllTaskTemplate(array $data): LengthAwarePaginator
    {
        return TaskTemplate::with([
            'company:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->dataFilter($data)
            ->orderBy('name')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTaskTemplate(array $data): TaskTemplate
    {
        $this->assertCompanyAllowed($data['company_id'] ?? null);

        return $this->loadData(TaskTemplate::create($this->clean($data)));
    }

    public function showTaskTemplate(TaskTemplate $taskTemplate): TaskTemplate
    {
        return $this->loadData($taskTemplate);
    }

    public function updateTaskTemplate(array $data, TaskTemplate $taskTemplate): TaskTemplate
    {
        $this->assertCompanyAllowed($taskTemplate->company_id);
        $this->assertCompanyAllowed($data['company_id'] ?? null);
        $taskTemplate->update($this->clean($data));

        return $this->loadData($taskTemplate);
    }

    public function destroyTaskTemplate(TaskTemplate $taskTemplate): bool
    {
        $this->assertCompanyAllowed($taskTemplate->company_id);

        $isUsed = Task::withoutGlobalScopes()
            ->where('origin_type', TaskTemplate::ORIGIN)
            ->where('origin_id', $taskTemplate->id)
            ->exists();
        if ($isUsed) {
            throw new ApiException('Tasks were created from this template. Deactivate it instead.', 422);
        }

        return $taskTemplate->delete();
    }

    public function getAllActiveTaskTemplate(?int $companyId): Collection
    {
        // Without a company: everything the user can reach (shared templates and
        // those of their companies, via the company scope).
        return TaskTemplate::active()
            ->when($companyId, fn ($query) => $query->availableFor($companyId))
            ->with('company:id,name')
            ->select('id', 'name', 'description', 'task_title', 'company_id')
            ->orderByRaw('company_id IS NULL')
            ->orderBy('name')
            ->get();
    }

    /**
     * An editable task draft built from the template. Nothing is saved.
     *
     * @return array<string, mixed>
     */
    public function draftFromTemplate(TaskTemplate $taskTemplate, ?int $companyId): array
    {
        if (! $taskTemplate->is_active) {
            throw new ApiException('This template is inactive.', 422);
        }

        $today = today();
        $dueIn = fn (?int $days) => $days === null ? null : $today->copy()->addDays($days)->toDateString();

        return [
            'template_id' => $taskTemplate->id,
            'template_name' => $taskTemplate->name,
            'company_id' => $taskTemplate->company_id ?? $companyId,
            'title' => $taskTemplate->task_title,
            'description' => $taskTemplate->task_description,
            'acceptance_criteria' => $taskTemplate->acceptance_criteria,
            'priority' => $taskTemplate->priority,
            'estimate_minutes' => $taskTemplate->estimate_minutes,
            'start_date' => $today->toDateString(),
            'due_date' => $dueIn($taskTemplate->due_in_days),
            'tags' => $taskTemplate->tags ?? [],
            'checklist' => $taskTemplate->checklist ?? [],
            'subtasks' => collect($taskTemplate->subtasks ?? [])->map(fn (array $subtask) => [
                'title' => $subtask['title'],
                'priority' => $subtask['priority'] ?? $taskTemplate->priority,
                'estimate_minutes' => $subtask['estimate_minutes'] ?? null,
                'due_date' => $dueIn($subtask['due_in_days'] ?? null),
            ])->values()->all(),
        ];
    }

    /**
     * Turn an existing task, its checklist and its open first-level subtasks into a template.
     */
    public function saveTaskAsTemplate(Task $task, array $data): TaskTemplate
    {
        $task->loadMissing(['tags', 'checklistItems']);
        $start = $task->start_date ?? $task->created_at->startOfDay();
        $daysFromStart = fn ($date) => $date ? max(0, (int) $start->diffInDays($date, false)) : null;

        $subtasks = $task->children()->withoutGlobalScopes()->whereNull('archived_at')->orderBy('id')->get()
            ->map(fn (Task $child) => array_filter([
                'title' => $child->title,
                'priority' => $child->priority,
                'estimate_minutes' => $child->estimate_minutes,
                'due_in_days' => $daysFromStart($child->due_date),
            ], fn ($value) => $value !== null))
            ->values()
            ->all();

        return $this->storeTaskTemplate([
            'company_id' => $task->company_id,
            'name' => $data['name'],
            'description' => $data['description'] ?? "Created from {$task->code}.",
            'task_title' => $task->title,
            'task_description' => $task->description,
            'acceptance_criteria' => $task->acceptance_criteria,
            'priority' => $task->priority,
            'estimate_minutes' => $task->estimate_minutes,
            'due_in_days' => $daysFromStart($task->due_date),
            'tags' => $task->tags->pluck('name')->all(),
            'checklist' => $task->checklistItems->pluck('title')->all(),
            'subtasks' => $subtasks,
            'is_active' => true,
        ]);
    }

    /**
     * Company templates need access to that company; shared templates
     * (no company) need access to every company.
     */
    private function assertCompanyAllowed(?int $companyId): void
    {
        $user = auth('api')->user();
        if ($companyId === null) {
            if (! $user->check('all.company.access')) {
                throw new ApiException('Only users with access to all companies can manage shared templates.', 403);
            }

            return;
        }

        isCompanyAccessible($companyId, $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        $data['company_id'] = isset($data['company_id']) ? (int) $data['company_id'] : null;
        $data['tags'] = array_values(array_unique(array_filter(array_map(
            fn ($tag) => TaskTag::normalizeName((string) $tag),
            $data['tags'] ?? []
        ))));
        $data['checklist'] = array_values(array_filter(array_map('trim', $data['checklist'] ?? [])));
        $data['subtasks'] = array_values($data['subtasks'] ?? []);

        return $data;
    }

    private function loadData(TaskTemplate $taskTemplate): TaskTemplate
    {
        return $taskTemplate->load([
            'company:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
