<?php

namespace App\Services\Task;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Task\TaskSavedView;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class TaskSavedViewService
{
    /**
     * The current user's views and the views shared with them: own first, then by name.
     */
    public function getAllTaskSavedView(): Collection
    {
        $user = auth('api')->user();
        $views = TaskSavedView::query()->visibleTo($user)->with('user:id,name')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])
            ->orderBy('name')
            ->get();
        $names = $this->audienceNames($views);
        $views->each(fn (TaskSavedView $view) => $view->setAttribute('audience_name', $names[$view->audience][$view->audience_id] ?? null));

        return $views;
    }

    public function storeTaskSavedView(array $data): TaskSavedView
    {
        $userId = auth('api')->id();
        if (TaskSavedView::where('user_id', $userId)->count() >= TaskSavedView::MAX_PER_USER) {
            throw new ApiException('You can save up to '.TaskSavedView::MAX_PER_USER.' views. Delete one you no longer use first.', 422);
        }

        return TaskSavedView::create([...$this->attributes($data), ...$this->sharing($data), 'user_id' => $userId]);
    }

    /**
     * Sharing changes only when the request says so, so updating a view's
     * filters keeps its audience.
     */
    public function updateTaskSavedView(array $data, TaskSavedView $savedView): TaskSavedView
    {
        $savedView->update([
            ...$this->attributes($data),
            ...(array_key_exists('audience', $data) ? $this->sharing($data) : []),
        ]);

        return $savedView;
    }

    public function destroyTaskSavedView(TaskSavedView $savedView): void
    {
        $savedView->delete();
    }

    /**
     * Who the user may share a view with: their own team, department and
     * company, and the departments and teams they lead.
     *
     * @return array<int, array{audience: string, id: int, name: string}>
     */
    public function audiences(?User $user = null): array
    {
        $user ??= auth('api')->user();
        if (! $user->employee_id || ! $user->check('task-view.share')) {
            return [];
        }
        $employee = Employee::withoutGlobalScopes()->whereKey($user->employee_id)->first(['id', 'company_id', 'department_id', 'team_id']);
        if (! $employee) {
            return [];
        }

        $teamIds = array_values(array_unique(array_filter([$employee->team_id, ...getMyTeamIds($employee->id)])));
        $departmentIds = array_values(array_unique(array_filter([$employee->department_id, ...getMyDepartmentIds($employee->id)])));
        $option = fn (string $audience) => fn ($unit) => ['audience' => $audience, 'id' => $unit->id, 'name' => $unit->name];

        return [
            ...Team::withoutGlobalScopes()->whereIn('id', $teamIds)->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map($option(TaskSavedView::AUDIENCE_TEAM)),
            ...Department::withoutGlobalScopes()->whereIn('id', $departmentIds)->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map($option(TaskSavedView::AUDIENCE_DEPARTMENT)),
            ...Company::withoutGlobalScopes()->whereKey($employee->company_id)->get(['id', 'name'])->map($option(TaskSavedView::AUDIENCE_COMPANY)),
        ];
    }

    /**
     * Empty filters are dropped so a view stores only what narrows the list.
     *
     * @return array{name: string, layout: string, group_by: ?string, filters: array<string, mixed>, columns: ?array<int, string>}
     */
    private function attributes(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'layout' => $data['layout'],
            'group_by' => $data['group_by'] ?? null,
            'filters' => array_filter($data['filters'] ?? [], fn ($value) => $value !== null && $value !== '' && $value !== false),
            'columns' => isset($data['columns']) ? array_values(array_unique($data['columns'])) : null,
        ];
    }

    /**
     * A view is shared only with an audience the user may reach, and only with the sharing permission.
     *
     * @return array{audience: ?string, audience_id: ?int}
     */
    private function sharing(array $data): array
    {
        if (empty($data['audience'])) {
            return ['audience' => null, 'audience_id' => null];
        }
        if (! auth('api')->user()->check('task-view.share')) {
            throw new ApiException('You do not have permission to share views.', 403);
        }
        $allowed = collect($this->audiences())->contains(fn (array $option) => $option['audience'] === $data['audience'] && $option['id'] === (int) ($data['audience_id'] ?? 0));
        if (! $allowed) {
            throw ValidationException::withMessages(['audience_id' => 'You can share only with your own team, department or company, or one you lead.']);
        }

        return ['audience' => $data['audience'], 'audience_id' => (int) $data['audience_id']];
    }

    /**
     * Names of the teams, departments and companies views are shared with.
     *
     * @return array<string, array<int, string>>
     */
    private function audienceNames(Collection $views): array
    {
        $idsOf = fn (string $audience) => $views->where('audience', $audience)->pluck('audience_id')->unique()->all();

        return [
            TaskSavedView::AUDIENCE_TEAM => Team::withoutGlobalScopes()->whereIn('id', $idsOf(TaskSavedView::AUDIENCE_TEAM))->pluck('name', 'id')->all(),
            TaskSavedView::AUDIENCE_DEPARTMENT => Department::withoutGlobalScopes()->whereIn('id', $idsOf(TaskSavedView::AUDIENCE_DEPARTMENT))->pluck('name', 'id')->all(),
            TaskSavedView::AUDIENCE_COMPANY => Company::withoutGlobalScopes()->whereIn('id', $idsOf(TaskSavedView::AUDIENCE_COMPANY))->pluck('name', 'id')->all(),
        ];
    }
}
