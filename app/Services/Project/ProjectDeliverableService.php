<?php

namespace App\Services\Project;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a project hands over. Project managers plan deliverables and accept
 * or reject them; the owner moves their own deliverable along and submits
 * it. Accepted deliverables are kept: they can be reopened, not deleted.
 */
final class ProjectDeliverableService
{
    private const TRACKED_FIELDS = ['name', 'description', 'milestone_id', 'owner_id', 'due_date'];

    public function __construct(protected ProjectService $projectService) {}

    public function getAllDeliverable(Project $project): Collection
    {
        $deliverables = $project->deliverables()
            ->with($this->relations())
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
        $this->addAbilities($project, $deliverables);

        return $deliverables;
    }

    public function storeDeliverable(Project $project, array $data): ProjectDeliverable
    {
        $this->assertManageable($project);
        $data = $this->checked($project, $data);

        $deliverable = DB::transaction(function () use ($project, $data) {
            $deliverable = $project->deliverables()->create([
                ...array_intersect_key($data, array_flip(self::TRACKED_FIELDS)),
                'status' => ProjectDeliverable::STATUS_PLANNED,
            ]);
            $this->projectService->record($project, 'deliverable_added', ['deliverable' => ['to' => $this->describe($deliverable)]]);

            return $deliverable;
        });

        return $this->showDeliverable($project, $deliverable);
    }

    public function updateDeliverable(Project $project, ProjectDeliverable $deliverable, array $data): ProjectDeliverable
    {
        $this->assertManageable($project);
        $data = $this->checked($project, $data);

        DB::transaction(function () use ($project, $deliverable, $data) {
            $deliverable->fill(array_intersect_key($data, array_flip(self::TRACKED_FIELDS)));
            $changes = [];
            foreach (self::TRACKED_FIELDS as $field) {
                if ($deliverable->isDirty($field)) {
                    $changes[$field] = ['from' => $this->plain($field, $deliverable->getOriginal($field)), 'to' => $this->plain($field, $deliverable->getAttribute($field))];
                }
            }
            $deliverable->save();
            if ($changes) {
                $this->projectService->record($project, 'deliverable_updated', [...$changes, 'deliverable' => ['to' => $this->describe($deliverable)]]);
            }
        });

        return $this->showDeliverable($project, $deliverable->refresh());
    }

    /**
     * Move a deliverable. Accepting, rejecting and reopening an accepted
     * deliverable are for project managers; rejecting and reopening need a note.
     *
     * @param  array{status: string, note?: string|null}  $data
     */
    public function changeStatus(Project $project, ProjectDeliverable $deliverable, array $data): ProjectDeliverable
    {
        $this->assertWritable($project);
        $user = auth('api')->user();
        $to = $data['status'];
        $note = $data['note'] ?? null;

        DB::transaction(function () use ($project, $deliverable, $user, $to, $note) {
            $locked = ProjectDeliverable::lockForUpdate()->findOrFail($deliverable->id);
            $from = $locked->status;
            if (! in_array($to, ProjectDeliverable::TRANSITIONS[$from] ?? [], true)) {
                throw new ApiException('A deliverable cannot move from '.ProjectDeliverable::STATUSES[$from].' to '.ProjectDeliverable::STATUSES[$to].'.', 422);
            }

            $isDecision = in_array($to, ProjectDeliverable::DECISIONS, true) || $from === ProjectDeliverable::STATUS_ACCEPTED;
            $isManager = $project->isManageableBy($user);
            if ($isDecision ? ! $isManager : ! ($isManager || ($user->employee_id && $locked->owner_id === $user->employee_id))) {
                throw new ApiException($isDecision
                    ? 'Only the project\'s managers can accept, reject or reopen a deliverable.'
                    : 'Only the owner or the project\'s managers can move this deliverable.', 403);
            }

            if (($to === ProjectDeliverable::STATUS_REJECTED || $from === ProjectDeliverable::STATUS_ACCEPTED) && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Explain why.']);
            }

            $deliverable->forceFill([
                'status' => $to,
                'submitted_at' => $to === ProjectDeliverable::STATUS_SUBMITTED ? now() : $locked->submitted_at,
                ...(in_array($to, ProjectDeliverable::DECISIONS, true)
                    ? ['decided_at' => now(), 'decided_by' => $user->id, 'decision_note' => $note]
                    : []),
            ])->save();

            $this->projectService->record($project, 'deliverable_status_changed', [
                'deliverable' => ['to' => $this->describe($deliverable)],
                'status' => [
                    'from' => ['id' => $from, 'name' => ProjectDeliverable::STATUSES[$from]],
                    'to' => ['id' => $to, 'name' => ProjectDeliverable::STATUSES[$to]],
                ],
            ], $note);
        });

        return $this->showDeliverable($project, $deliverable->refresh());
    }

    public function destroyDeliverable(Project $project, ProjectDeliverable $deliverable): ProjectDeliverable
    {
        $this->assertManageable($project);
        if ($deliverable->isAccepted()) {
            throw new ApiException('An accepted deliverable is kept for the record. Reopen it instead.', 422);
        }

        DB::transaction(function () use ($project, $deliverable) {
            $this->projectService->record($project, 'deliverable_removed', ['deliverable' => ['from' => $this->describe($deliverable)]]);
            $deliverable->delete();
        });

        return $deliverable;
    }

    public function showDeliverable(Project $project, ProjectDeliverable $deliverable): ProjectDeliverable
    {
        $deliverable->load($this->relations());
        $this->addAbilities($project, collect([$deliverable]));

        return $deliverable;
    }

    /**
     * The milestone must be one of this project's; the owner an active employee.
     */
    private function checked(Project $project, array $data): array
    {
        foreach (['milestone_id', 'owner_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $data[$field] === null ? null : (int) $data[$field];
            }
        }

        if (! empty($data['milestone_id']) && ! $project->milestones()->whereKey($data['milestone_id'])->exists()) {
            throw ValidationException::withMessages(['milestone_id' => 'The milestone must belong to this project.']);
        }

        if (! empty($data['owner_id']) && ! Employee::query()->where('is_active', true)->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'The owner is inactive or outside your access.']);
        }

        return $data;
    }

    private function addAbilities(Project $project, Collection $deliverables): void
    {
        $user = auth('api')->user();
        $isManager = $project->isManageableBy($user) && ! $project->isArchived();

        $deliverables->each(function (ProjectDeliverable $deliverable) use ($user, $isManager) {
            $isOwner = $user->employee_id && $deliverable->owner_id === $user->employee_id && ! $deliverable->project?->isArchived();
            $deliverable->abilities = [
                'manage' => $isManager,
                'statuses' => collect(ProjectDeliverable::TRANSITIONS[$deliverable->status] ?? [])
                    ->filter(fn (string $to) => in_array($to, ProjectDeliverable::DECISIONS, true) || $deliverable->isAccepted() ? $isManager : ($isManager || $isOwner))
                    ->values()
                    ->all(),
            ];
        });
    }

    private function assertManageable(Project $project): void
    {
        $this->assertWritable($project);
        if (! $project->isManageableBy(auth('api')->user())) {
            throw new ApiException('You are not allowed to manage this project.', 403);
        }
    }

    private function assertWritable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new ApiException('Restore this project before changing it.', 422);
        }
    }

    private function plain(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if ($value !== null && $field === 'owner_id') {
            return ['id' => (int) $value, 'name' => Employee::withoutGlobalScopes()->whereKey($value)->value('name')];
        }

        if ($value !== null && $field === 'milestone_id') {
            return ['id' => (int) $value, 'name' => DB::table('project_milestones')->where('id', $value)->value('name')];
        }

        return $value;
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(ProjectDeliverable $deliverable): array
    {
        return ['id' => $deliverable->id, 'name' => $deliverable->name];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return ['milestone:id,name,due_date', 'owner:id,name,code,image', 'decidedBy:id,name,image,email', 'project:id,archived_at'];
    }
}
