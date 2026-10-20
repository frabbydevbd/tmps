<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\User;
use App\Services\Project\ProjectService;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Groups the task demo data into projects in every status, created through
 * ProjectService while "travelling" back in time so their history reads
 * naturally. Needs TaskDemoSeeder first. Re-running is a no-op.
 */
class ProjectDemoSeeder extends Seeder
{
    private ProjectService $projects;

    private TaskService $tasks;

    private CarbonImmutable $today;

    private Company $company;

    public function run(): void
    {
        $company = Company::where('name', TaskDemoSeeder::COMPANY_NAME)->first();
        $admin = User::whereHas('role.permissions', fn ($q) => $q->where('slug', 'all.project.access'))->first();
        if (! $company || ! $admin) {
            $this->command?->error('Run TaskDemoSeeder and PermissionSeeder (with an admin role) first.');

            return;
        }

        $this->grantDemoRoles();

        if (Project::where('company_id', $company->id)->exists()) {
            $this->command?->info('Project demo data already exists.');

            return;
        }

        $this->projects = app(ProjectService::class);
        $this->tasks = app(TaskService::class);
        $this->today = CarbonImmutable::today();
        $this->company = $company;

        DB::transaction(fn () => $this->createProjects($admin));

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Project demo data ready:');
        $this->command?->line('  demo.manager@tmps.test manages "Customer self-service portal" and the website refresh');
        $this->command?->line('  demo.member@tmps.test  manages "CI reliability", which is past its planned end');
    }

    /**
     * The demo manager may run projects; the demo member may also see the ones they are on.
     */
    private function grantDemoRoles(): void
    {
        $grants = [
            'Demo Task Manager' => ['project.access', 'project.create', 'project.edit', 'project.destroy'],
            'Demo Task Member' => ['project.access', 'project.create', 'project.edit'],
        ];

        foreach ($grants as $roleName => $slugs) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $slugs)->pluck('id'));
                cache()->forget("role:{$role->id}:permissions");
            }
        }
    }

    private function createProjects(User $admin): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->firstOrFail();

        // Active, on track: the portal launch and its follow-up work.
        $this->actAs($manager, 32);
        $portal = $this->projects->storeProject([
            'name' => 'Customer self-service portal',
            'description' => "Let customers log in, follow their tickets and download invoices without calling support.\nFirst public release is planned for next month.",
            'member_ids' => [$person('karim')->id, $person('nusrat')->id, $person('farhana')->id],
            'planned_start_date' => $this->day(-30),
            'planned_end_date' => $this->day(14),
        ]);
        $this->actAs($manager, 30);
        $portal = $this->status($portal, Project::STATUS_ACTIVE);
        $this->addTasks($portal, $manager, 28, [
            'Launch customer self-service portal',
            'Announce the customer portal launch',
            'Write the deployment runbook',
            'Update the API rate limit docs',
        ]);

        // Active and past its planned end: the developer manages it.
        $this->actAs($member, 20);
        $ci = $this->projects->storeProject([
            'name' => 'CI reliability',
            'description' => 'Get the main pipeline green and keep it that way.',
            'member_ids' => [$person('farhana')->id],
            'planned_start_date' => $this->day(-20),
            'planned_end_date' => $this->day(-3),
        ]);
        $this->actAs($member, 19);
        $ci = $this->status($ci, Project::STATUS_ACTIVE);
        $this->addTasks($ci, $member, 18, ['Fix flaky checkout test on CI', 'Fix flaky login test on CI']);
        $this->actAs($member, 5);
        $this->projects->updateProject(['planned_end_date' => $this->day(-3), 'description' => 'Get the main pipeline green and keep it that way. Extended once after the checkout test regression.', 'lock_version' => $ci->refresh()->lock_version], $ci);

        // On hold, in Operations: only admins and the people on it see it.
        $this->actAs($admin, 25);
        $infra = $this->projects->storeProject([
            'name' => 'Infrastructure hardening',
            'description' => 'Patch, monitor and renew certificates across production.',
            'manager_id' => $person('tanvir')->id,
            'planned_start_date' => $this->day(-25),
            'planned_end_date' => $this->day(30),
        ]);
        $infra = $this->status($infra, Project::STATUS_ACTIVE);
        $this->addTasks($infra, $admin, 24, ['Quarterly security patching for production servers', 'Renew SSL certificates', 'Set up staging monitoring alerts']);
        $this->actAs($admin, 6);
        $this->status($infra, Project::STATUS_ON_HOLD, 'Waiting for the new hosting contract.');

        // Completed: all of its work is done.
        $this->actAs($admin, 40);
        $handbook = $this->projects->storeProject([
            'name' => 'Employee handbook refresh',
            'manager_id' => $person('sadia')->id,
            'planned_start_date' => $this->day(-40),
            'planned_end_date' => $this->day(-10),
        ]);
        $handbook = $this->status($handbook, Project::STATUS_ACTIVE);
        $this->addTasks($handbook, $admin, 38, ['Update employee handbook']);
        $this->actAs($admin, 9);
        $this->status($handbook, Project::STATUS_COMPLETED);

        // Planning: no tasks yet, managed by the demo manager.
        $this->actAs($manager, 2);
        $this->projects->storeProject([
            'name' => 'Company website refresh',
            'description' => 'New look, faster pages and an up-to-date careers section.',
            'member_ids' => [$person('nusrat')->id],
            'planned_start_date' => $this->day(10),
            'planned_end_date' => $this->day(70),
        ]);

        // Cancelled and archived: its task stays linked for history.
        $this->actAs($admin, 15);
        $legacy = $this->projects->storeProject([
            'name' => 'Legacy reporting migration',
            'manager_id' => $person('karim')->id,
            'planned_start_date' => $this->day(-15),
            'planned_end_date' => $this->day(20),
        ]);
        $this->addTasks($legacy, $admin, 14, ['Migrate legacy reporting jobs']);
        $this->actAs($admin, 8);
        $legacy = $this->status($legacy, Project::STATUS_CANCELLED, 'Replaced by the new analytics platform.');
        $this->actAs($admin, 7);
        $this->projects->archiveProject($legacy, 'Kept for reference only.');
    }

    /**
     * Move each named top-level task, and its subtasks, into the project.
     *
     * @param  array<int, string>  $titles
     */
    private function addTasks(Project $project, User $actor, int $daysAgo, array $titles): void
    {
        foreach ($titles as $title) {
            $task = Task::where('company_id', $this->company->id)->where('title', $title)->whereNull('parent_id')->firstOrFail();
            // Never move a task into a project before the task existed.
            $this->actAs($actor, min($daysAgo, (int) $task->created_at->startOfDay()->diffInDays($this->today, true)));
            // Archived tasks are read-only through the service; link them directly.
            $task->isArchived()
                ? $task->forceFill(['project_id' => $project->id])->saveQuietly()
                : $this->tasks->applyChanges($task, ['project_id' => $project->id]);
            // IDs are read first: MySQL cannot update tasks from a subquery on tasks.
            $childIds = Task::where('parent_id', $task->id)->pluck('id');
            $grandchildIds = Task::whereIn('parent_id', $childIds)->pluck('id');
            Task::whereIn('id', $childIds->merge($grandchildIds))->update(['project_id' => $project->id]);
        }
    }

    private function status(Project $project, string $status, ?string $reason = null): Project
    {
        return $this->projects->changeStatus($project->refresh(), ['status' => $status, 'reason' => $reason]);
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(9 + ($daysAgo % 8), 20 + ($daysAgo % 30));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
