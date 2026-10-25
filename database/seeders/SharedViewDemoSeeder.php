<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Task\TaskSavedView;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Table, calendar and shared views on top of the saved view demo: the
 * manager shares an Engineering table with the department and a due-date
 * calendar with the company; the member keeps a personal table. Needs
 * TaskViewDemoSeeder first. Re-running keeps existing views.
 */
class SharedViewDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->whereNotNull('employee_id')->first();
        $member = User::where('email', 'demo.member@tmps.test')->whereNotNull('employee_id')->first();
        if (! $manager || ! $member) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }

        $this->grant($manager->role, ['task-view.share']);
        Role::whereHas('permissions', fn ($query) => $query->where('slug', 'task-status.edit'))->get()
            ->each(fn (Role $role) => $this->grant($role, ['task-view.share']));

        $employee = Employee::withoutGlobalScopes()->whereKey($manager->employee_id)->first(['id', 'company_id', 'department_id']);
        $departmentId = $employee->department_id
            ?? Employee::withoutGlobalScopes()->whereKey($member->employee_id)->value('department_id');

        $views = [
            [$manager, 'Engineering tracker', 'table', [], ['status', 'assignee', 'project', 'due_date', 'logged', 'progress'],
                $departmentId ? TaskSavedView::AUDIENCE_DEPARTMENT : null, $departmentId],
            [$manager, 'Due this month', 'calendar', [], null, TaskSavedView::AUDIENCE_COMPANY, $employee->company_id],
            [$manager, 'Overdue work', 'table', ['overdue' => 1], ['status', 'priority', 'assignee', 'due_date', 'department'], null, null],
            [$member, 'My table', 'table', ['involvement' => 'assigned'], ['status', 'priority', 'project', 'due_date', 'estimate', 'logged'], null, null],
        ];

        foreach ($views as [$user, $name, $layout, $filters, $columns, $audience, $audienceId]) {
            TaskSavedView::firstOrCreate(
                ['user_id' => $user->id, 'name' => $name],
                ['layout' => $layout, 'filters' => $filters, 'columns' => $columns, 'audience' => $audience, 'audience_id' => $audience ? $audienceId : null],
            );
        }

        $this->command?->info('Shared view demo data ready:');
        $this->command?->line('  demo.manager@tmps.test → Tasks → Views: "Engineering tracker" (table, shared with the department), "Due this month" (calendar, shared with the company)');
        $this->command?->line('  demo.member@tmps.test  → Tasks → Views → Shared with me: both of them, plus a personal "My table"');
    }

    /**
     * @param  array<int, string>  $slugs
     */
    private function grant(Role $role, array $slugs): void
    {
        $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $slugs)->pluck('id'));
        cache()->forget("role:{$role->id}:permissions");
    }
}
