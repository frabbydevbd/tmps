<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\TimeTracking\TimeEntry;
use App\Models\TimeTracking\TimeLock;
use App\Models\TimeTracking\Timesheet;
use App\Models\TimeTracking\TimeTimer;
use App\Models\User;
use App\Services\TimeTracking\TimesheetService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Timer, timesheet and report walk-through on top of the time entry demo:
 * the member's week before last approved by the manager, last week waiting
 * for the manager, a company lock date before last week and a running
 * timer. Each part is added once. Needs TimeEntryDemoSeeder first.
 */
class TimesheetDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->whereNotNull('employee_id')->first();
        $member = User::where('email', 'demo.member@tmps.test')->whereNotNull('employee_id')->first();
        if (! $manager || ! $member) {
            $this->command?->error('Run TaskDemoSeeder and TimeEntryDemoSeeder first.');

            return;
        }

        $this->grantRoles($manager, $member);
        getMyDepartmentIds($manager->employee_id, true);
        getMyTeamIds($manager->employee_id, true);

        $thisWeek = TimesheetService::weekStart(today()->toDateString());
        $lastWeek = $thisWeek->subWeek();
        $weekBefore = $thisWeek->subWeeks(2);
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($manager, $member, $lastWeek, $weekBefore, $now) {
            if (! Timesheet::where('employee_id', $member->employee_id)->exists()) {
                $service = app(TimesheetService::class);

                // A week without time cannot be submitted (older demo data may not reach it).
                if ($this->hasTime($member, $weekBefore)) {
                    $this->actAt($member, $lastWeek->setTime(9, 30));
                    $service->submit($weekBefore->toDateString(), 'All client work is on the portal tasks.');
                    $this->actAt($manager, $lastWeek->addDay()->setTime(11, 0));
                    $service->approve(Timesheet::where('employee_id', $member->employee_id)->where('week_start', $weekBefore->toDateString())->firstOrFail());
                }

                if ($this->hasTime($member, $lastWeek)) {
                    $this->actAt($member, $now->subHours(3));
                    $service->submit($lastWeek->toDateString(), null);
                }
            }

            $companyId = Employee::withoutGlobalScopes()->whereKey($member->employee_id)->value('company_id');
            if (! TimeLock::where('company_id', $companyId)->exists()) {
                $this->actAt($manager, $now->subHours(2));
                TimeLock::create([
                    'company_id' => $companyId,
                    'locked_until' => $lastWeek->subDay()->toDateString(),
                    'reason' => 'Payroll closed up to '.$lastWeek->subDay()->format('j M'),
                    'created_by' => $manager->id,
                    'created_at' => now(),
                ]);
            }

            $this->startTimer($member);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        auth('api')->forgetUser();

        $this->command?->info('Timesheet demo data ready:');
        $this->command?->line('  demo.member@tmps.test → timer running in the top bar; My Work → Timesheet: last week submitted, week before approved');
        $this->command?->line('  demo.manager@tmps.test → Timesheet Approvals (menu): the member\'s last week waits for a decision');
        $this->command?->line('  Time up to '.$lastWeek->subDay()->format('j M').' is locked for the demo company (Settings → Time Locks)');
        $this->command?->line('  Reports (menu): time, tasks and estimate vs actual, with CSV export');
    }

    /**
     * Managers approve their department's weeks; admins (who manage task
     * statuses) approve anyone's, lock periods and see every report.
     */
    private function grantRoles(User $manager, User $member): void
    {
        $this->grant($manager->role, ['timesheet.approve', 'report.access']);
        $this->grant($member->role, ['report.access']);
        Role::whereHas('permissions', fn ($query) => $query->where('slug', 'task-status.edit'))->get()
            ->each(fn (Role $role) => $this->grant($role, ['all.timesheet.access', 'timesheet.lock', 'report.access']));
    }

    /**
     * @param  array<int, string>  $slugs
     */
    private function grant(Role $role, array $slugs): void
    {
        $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $slugs)->pluck('id'));
        cache()->forget("role:{$role->id}:permissions");
    }

    private function startTimer(User $member): void
    {
        if (TimeTimer::where('employee_id', $member->employee_id)->exists()) {
            return;
        }

        $task = Task::query()->whereNull('archived_at')->where('assignee_id', $member->employee_id)
            ->whereHas('status', fn ($query) => $query->where('category', TaskStatus::CATEGORY_IN_PROGRESS))->first()
            ?? Task::query()->whereNull('archived_at')->where('assignee_id', $member->employee_id)->open()->first();
        if (! $task) {
            return;
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        TimeTimer::create([
            'employee_id' => $member->employee_id,
            'task_id' => $task->id,
            'description' => 'Reviewing the login flow',
            'is_billable' => true,
            'running_since' => now()->subMinutes(47),
            'elapsed_seconds' => 0,
            'started_at' => now()->subMinutes(47),
        ]);
    }

    private function hasTime(User $user, CarbonImmutable $weekStart): bool
    {
        return TimeEntry::where('employee_id', $user->employee_id)
            ->whereBetween('work_date', [$weekStart->toDateString(), $weekStart->addDays(6)->toDateString()])
            ->exists();
    }

    private function actAt(User $user, CarbonImmutable $moment): void
    {
        auth('api')->setUser($user);
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }
}
