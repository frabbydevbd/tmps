<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Lets the demo logins and the admin role log time, and fills the last two
 * weeks of the demo logins' timesheets from their own tasks. Needs
 * TaskDemoSeeder first. Re-running keeps existing entries.
 */
class TimeEntryDemoSeeder extends Seeder
{
    private const SLUGS = ['time-entry.access', 'time-entry.create', 'time-entry.edit', 'time-entry.destroy'];

    public function run(): void
    {
        $users = User::whereIn('email', ['demo.manager@tmps.test', 'demo.member@tmps.test'])
            ->whereNotNull('employee_id')
            ->get();
        if ($users->isEmpty()) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }

        $this->grantRoles($users);

        $today = CarbonImmutable::today();
        foreach ($users as $index => $user) {
            if (TimeEntry::where('employee_id', $user->employee_id)->exists()) {
                continue;
            }

            $tasks = Task::query()
                ->whereNull('archived_at')
                ->where(fn ($q) => $q->where('assignee_id', $user->employee_id)
                    ->orWhereHas('members', fn ($mq) => $mq->whereKey($user->employee_id)))
                ->orderBy('id')
                ->limit(6)
                ->get(['id', 'project_id']);
            if ($tasks->isEmpty()) {
                continue;
            }

            for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
                $date = $today->subDays($daysAgo);
                if (! in_array($date->dayOfWeekIso, config('workload.default_working_days'), true)) {
                    continue;
                }

                // A steady, repeatable pattern: two or three entries a day.
                $slots = [[150, true], [90, $daysAgo % 2 === 0], [120, false]];
                $count = 2 + (($daysAgo + $index) % 2);
                foreach (array_slice($slots, 0, $count) as $slot => [$minutes, $billable]) {
                    $task = $tasks[($daysAgo + $slot + $index) % $tasks->count()];
                    TimeEntry::create([
                        'employee_id' => $user->employee_id,
                        'task_id' => $task->id,
                        'project_id' => $task->project_id,
                        'work_date' => $date->toDateString(),
                        'minutes' => $minutes,
                        'is_billable' => $billable,
                        'description' => $billable ? 'Client work' : 'Internal work',
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);
                }
            }
        }
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function grantRoles(Collection $users): void
    {
        $permissionIds = Permission::whereIn('slug', self::SLUGS)->pluck('id');
        $adminRoleIds = Role::whereHas('permissions', fn ($q) => $q->where('slug', 'all.task.access'))->pluck('id');

        foreach ($users->pluck('role_id')->merge($adminRoleIds)->unique() as $roleId) {
            Role::find($roleId)?->permissions()->syncWithoutDetaching($permissionIds);
            cache()->forget("role:{$roleId}:permissions");
        }
    }
}
