<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Configaration\Gender;
use App\Models\Employee\Employee;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\Task\TaskTemplate;
use App\Models\User;
use App\Services\Task\TaskChecklistService;
use App\Services\Task\TaskDependencyService;
use App\Services\Task\TaskRecurrenceService;
use App\Services\Task\TaskService;
use App\Services\Task\TaskTemplateService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * A small engineering organization with tasks in every lifecycle state.
 * Tasks are created through TaskService while "travelling" back in time, so
 * the activity history looks like real usage. Re-running is a no-op.
 */
class TaskDemoSeeder extends Seeder
{
    public const COMPANY_NAME = 'Acme Holdings Ltd (Demo)';

    public const DEMO_PASSWORD = 'Demo@12345';

    private TaskService $tasks;

    private CarbonImmutable $today;

    /** @var array<string, int> */
    private array $statusIds;

    /** @var array<string, Employee> */
    private array $people = [];

    public function run(): void
    {
        $admin = User::whereHas('role.permissions', fn ($q) => $q->where('slug', 'all.task.access'))->first();
        if (! $admin) {
            $this->command?->error('No user with all.task.access exists. Run AccessSeeder and UserSeeder first.');

            return;
        }

        $this->tasks = app(TaskService::class);
        $this->today = CarbonImmutable::today();
        $this->statusIds = TaskStatus::where('is_active', true)->orderBy('display_order')->get()
            ->unique('category')->pluck('id', 'category')->all();

        if (Company::where('name', self::COMPANY_NAME)->exists()) {
            $this->command?->info('Base task demo data already exists.');
        } else {
            DB::transaction(function () use ($admin) {
                $this->actAs($admin, 30);
                [$company, $engineering, $operations, $platform] = $this->createOrganization();
                [$manager, $member] = $this->createDemoUsers($admin, $company, $engineering->branch_id);
                $this->createTasks($admin, $manager, $member, $company, $engineering, $operations, $platform);
            });
        }

        DB::transaction(fn () => $this->addChecklistsTagsAndDependencies($admin));
        DB::transaction(fn () => $this->addTemplatesAndCopies($admin));
        DB::transaction(fn () => $this->addRecurringSeries($admin));
        DB::transaction(fn () => $this->addCrossTeamWork());
        DB::transaction(fn () => $this->addReviewFlow());

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Task demo data ready. Demo logins (password '.self::DEMO_PASSWORD.'):');
        $this->command?->line('  demo.manager@tmps.test — Engineering head, sees Engineering tasks and his own');
        $this->command?->line('  demo.member@tmps.test  — Developer, sees only tasks he is involved in');
        $this->command?->line('  The manager reviews the developer\'s work: see "To review" on the task list.');
    }

    /**
     * @return array{0: Company, 1: Department, 2: Department, 3: Team}
     */
    private function createOrganization(): array
    {
        $company = Company::create([
            'name' => self::COMPANY_NAME,
            'slug' => 'acme-holdings-demo',
            'industry' => 'Technology',
            'is_active' => true,
        ]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'name' => 'Dhaka HQ',
            'code' => 'DEMO-DHK',
            'address_line_one' => 'House 12, Road 5, Gulshan',
            'city' => 'Dhaka',
            'country' => 'Bangladesh',
            'is_head_office' => true,
            'is_active' => true,
        ]);
        $engineering = Department::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Engineering', 'code' => 'DEMO-ENG', 'is_active' => true]);
        $operations = Department::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Operations', 'code' => 'DEMO-OPS', 'is_active' => true]);
        $platform = Team::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'department_id' => $engineering->id, 'name' => 'Platform', 'code' => 'DEMO-PLT', 'is_active' => true]);

        $genderId = Gender::value('id');
        $staff = [
            'rahim' => ['Rahim', 'Uddin', $engineering, $platform],
            'karim' => ['Karim', 'Hasan', $engineering, $platform],
            'nusrat' => ['Nusrat', 'Jahan', $engineering, $platform],
            'farhana' => ['Farhana', 'Akter', $engineering, null],
            'tanvir' => ['Tanvir', 'Ahmed', $operations, null],
            'sadia' => ['Sadia', 'Islam', null, null],
        ];
        foreach ($staff as $key => [$first, $last, $department, $team]) {
            $this->people[$key] = Employee::create([
                'code' => 'DEMO-'.strtoupper($key),
                'first_name' => $first,
                'last_name' => $last,
                'email' => "{$key}.demo@tmps.test",
                'gender_id' => $genderId,
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'department_id' => $department?->id,
                'team_id' => $team?->id,
                'joining_at' => $this->today->subYear()->toDateString(),
                'is_active' => true,
                'is_auth' => in_array($key, ['rahim', 'karim'], true),
            ]);
        }

        DB::table('department_superiors')->insert([
            'department_id' => $engineering->id,
            'employee_id' => $this->people['rahim']->id,
            'type' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        cache()->forget("employee:{$this->people['rahim']->id}:departments");
        cache()->forget("employee:{$this->people['rahim']->id}:department_ids");

        return [$company, $engineering, $operations, $platform];
    }

    /**
     * A department head and a developer, neither with all.task.access, so the
     * involvement and supervision visibility rules can be tried out.
     *
     * @return array{0: User, 1: User}
     */
    private function createDemoUsers(User $admin, Company $company, int $branchId): array
    {
        $roles = [
            'Demo Task Manager' => ['task.access', 'task.create', 'task.edit', 'task.destroy', 'task-status.access'],
            'Demo Task Member' => ['task.access', 'task.create', 'task.edit'],
        ];
        $users = [];
        foreach ($roles as $roleName => $slugs) {
            $role = Role::firstOrCreate(['name' => $roleName], ['is_active' => true]);
            $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
            $admin->role->subRoles()->syncWithoutDetaching($role->id);
            cache()->forget("role:{$role->id}:permissions");
            $users[] = $role;
        }
        cache()->forget("employee:{$admin->role_id}:roles");
        cache()->forget("employee:{$admin->role_id}:role_ids");
        cache()->forget("role:{$admin->role_id}:permission_all_ids");

        $accounts = [
            ['demo.manager@tmps.test', 'rahim', $users[0]],
            ['demo.member@tmps.test', 'karim', $users[1]],
        ];

        return array_map(function (array $account) use ($company, $branchId) {
            [$email, $person, $role] = $account;
            $employee = $this->people[$person];
            $user = User::create([
                'role_id' => $role->id,
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'username' => $employee->code,
                'email' => $email,
                'password' => Hash::make(self::DEMO_PASSWORD),
                'is_active' => true,
            ]);
            DB::table('user_company_scopes')->insert([
                'user_id' => $user->id,
                'company_id' => $company->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_branch_scopes')->insert([
                'user_id' => $user->id,
                'branch_id' => $branchId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach (['companies', 'company_ids', 'branches', 'branch_ids'] as $key) {
                cache()->forget("user:{$user->id}:{$key}");
            }

            return $user;
        }, $accounts);
    }

    private function createTasks(User $admin, User $manager, User $member, Company $company, Department $engineering, Department $operations, Team $platform): void
    {
        $p = $this->people;
        $base = ['company_id' => $company->id, 'branch_id' => $engineering->branch_id];
        $engineeringTask = [...$base, 'department_id' => $engineering->id, 'team_id' => $platform->id];

        // A parent task with nested subtasks in different states.
        $this->actAs($manager, 21);
        $portal = $this->tasks->storeTask([
            ...$engineeringTask,
            'title' => 'Launch customer self-service portal',
            'description' => "First public release of the self-service portal.\nCovers login, ticket tracking and invoices.",
            'acceptance_criteria' => "Customers can log in with SSO\nOpen tickets are visible with their status\nInvoices can be downloaded as PDF",
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $p['karim']->id,
            'member_ids' => [$p['nusrat']->id, $p['farhana']->id],
            'follower_ids' => [$p['rahim']->id],
            'start_date' => $this->day(-21),
            'due_date' => $this->day(5),
            'estimate_minutes' => 80 * 60,
        ]);
        $design = $this->subtask($portal, 'Design login and SSO screens', $p['nusrat'], -20, -8, Task::PRIORITY_HIGH, 16 * 60);
        $api = $this->subtask($portal, 'Build ticket tracking API', $p['karim'], -18, 2, Task::PRIORITY_HIGH, 24 * 60);
        $invoice = $this->subtask($portal, 'Invoice PDF export', $p['karim'], -18, 6, Task::PRIORITY_MEDIUM, 12 * 60);
        $this->subtask($portal, 'Customer UAT sign-off', $p['farhana'], -2, 9, Task::PRIORITY_MEDIUM, 6 * 60);

        $this->actAs($member, 18);
        $this->transition($portal, 'in_progress');
        $this->actAs($member, 17);
        $this->transition($api, 'in_progress');
        $contractTests = $this->subtask($api, 'Write API contract tests', $p['farhana'], -10, 1, Task::PRIORITY_MEDIUM, 8 * 60);

        $this->actAs($manager, 16);
        $this->transition($design, 'in_progress');
        $this->actAs($manager, 9);
        $this->transition($design, 'done');

        $this->actAs($manager, 6);
        $this->transition($invoice, 'cancelled', 'Moved to phase 2 after the client call on scope.');
        $portal = $this->update($portal, ['priority' => Task::PRIORITY_URGENT, 'due_date' => $this->day(5)]);

        $this->actAs($member, 3);
        $this->transition($contractTests, 'in_progress');
        $this->actAs($member, 1);
        $this->transition($api, 'review');

        // Completed, then reopened with a reason.
        $this->actAs($member, 12);
        $flaky = $this->tasks->storeTask([
            ...$engineeringTask,
            'title' => 'Fix flaky login test on CI',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $p['karim']->id,
            'due_date' => $this->day(-4),
            'estimate_minutes' => 3 * 60,
        ]);
        $this->transition($flaky, 'in_progress');
        $this->actAs($member, 10);
        $this->transition($flaky, 'done');
        $this->actAs($manager, 4);
        $this->transition($flaky, 'in_progress', 'Failing again on the nightly pipeline.');
        $this->update($flaky, ['due_date' => $this->day(2)]);

        // Department work the developer cannot see but the department head can.
        $this->actAs($admin, 14);
        $budget = $this->tasks->storeTask([
            ...$base,
            'department_id' => $engineering->id,
            'title' => 'Prepare Q4 engineering budget',
            'description' => 'Headcount, cloud spend and tooling licences for next quarter.',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $p['rahim']->id,
            'start_date' => $this->day(-14),
            'due_date' => $this->day(8),
            'estimate_minutes' => 10 * 60,
        ]);
        $this->transition($budget, 'in_progress');

        // Operations work: visible to admins only (plus Tanvir if he had a login).
        $this->actAs($admin, 25);
        $patching = $this->tasks->storeTask([
            ...$base,
            'department_id' => $operations->id,
            'title' => 'Quarterly security patching for production servers',
            'acceptance_criteria' => "All production hosts patched\nNo critical CVEs open in the scanner",
            'priority' => Task::PRIORITY_URGENT,
            'assignee_id' => $p['tanvir']->id,
            'start_date' => $this->day(-25),
            'due_date' => $this->day(-3),
            'estimate_minutes' => 12 * 60,
        ]);
        $this->transition($patching, 'in_progress');
        $this->tasks->storeTask([
            ...$base,
            'department_id' => $operations->id,
            'title' => 'Renew SSL certificates',
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $p['tanvir']->id,
            'due_date' => $this->day(12),
            'estimate_minutes' => 2 * 60,
        ]);
        $this->tasks->storeTask([
            ...$base,
            'department_id' => $operations->id,
            'title' => 'Set up staging monitoring alerts',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $p['tanvir']->id,
            'due_date' => $this->day(-1),
        ]);

        // HR task the developer only follows.
        $this->actAs($admin, 8);
        $this->tasks->storeTask([
            ...$base,
            'title' => 'Onboard two new support engineers',
            'description' => 'Laptops, accounts and a buddy for each new joiner.',
            'priority' => Task::PRIORITY_LOW,
            'assignee_id' => $p['sadia']->id,
            'follower_ids' => [$p['karim']->id],
            'due_date' => $this->day(20),
        ]);
        $handbook = $this->tasks->storeTask([
            ...$base,
            'title' => 'Update employee handbook',
            'priority' => Task::PRIORITY_LOW,
            'assignee_id' => $p['sadia']->id,
            'due_date' => $this->day(-5),
        ]);
        $this->actAs($admin, 6);
        $this->transition($handbook, 'done');

        // Archived instead of deleted.
        $this->actAs($manager, 15);
        $legacy = $this->tasks->storeTask([
            ...$engineeringTask,
            'title' => 'Migrate legacy reporting jobs',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $p['karim']->id,
        ]);
        $this->actAs($manager, 7);
        $this->tasks->archiveTask($legacy, 'Duplicate of the reporting revamp project.');

        // Fresh, unassigned work.
        $this->actAs($member, 0);
        $this->tasks->storeTask([
            ...$engineeringTask,
            'title' => 'Investigate slow dashboard queries',
            'description' => 'Dashboard takes 6s to load for large companies.',
            'priority' => Task::PRIORITY_HIGH,
            'due_date' => $this->day(14),
        ]);
    }

    /**
     * Increment 1.3 walk-through data on top of the base scenario. Skipped
     * once the demo tasks have tags.
     */
    private function addChecklistsTagsAndDependencies(User $admin): void
    {
        $companyId = Company::where('name', self::COMPANY_NAME)->value('id');
        $tasks = Task::withoutGlobalScopes()->where('company_id', $companyId)->get()->keyBy('title');
        if (DB::table('task_tag')->whereIn('task_id', $tasks->pluck('id'))->exists()) {
            $this->command?->info('Checklist, tag and dependency demo data already exists.');

            return;
        }

        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $task = fn (string $title) => $tasks[$title]->refresh();
        $checklists = app(TaskChecklistService::class);
        $dependencies = app(TaskDependencyService::class);

        $this->actAs($manager, 5);
        foreach ([
            'Launch customer self-service portal' => ['customer-portal', 'release'],
            'Design login and SSO screens' => ['design', 'customer-portal'],
            'Build ticket tracking API' => ['backend', 'api'],
            'Write API contract tests' => ['backend', 'testing'],
            'Customer UAT sign-off' => ['customer-portal', 'release'],
            'Fix flaky login test on CI' => ['testing', 'ci'],
            'Investigate slow dashboard queries' => ['performance', 'backend'],
            'Prepare Q4 engineering budget' => ['planning'],
        ] as $title => $tags) {
            $this->update($task($title), ['tags' => $tags]);
        }

        $this->actAs($admin, 5);
        foreach ([
            'Quarterly security patching for production servers' => ['security', 'infra'],
            'Renew SSL certificates' => ['security', 'infra'],
            'Set up staging monitoring alerts' => ['infra'],
            'Onboard two new support engineers' => ['hr'],
        ] as $title => $tags) {
            $this->update($task($title), ['tags' => $tags]);
        }

        $addChecklist = function (string $title, array $items) use ($task, $checklists) {
            foreach ($items as $itemTitle => $done) {
                $item = $checklists->storeItem($task($title), ['title' => $itemTitle]);
                if ($done) {
                    $checklists->updateItem($task($title), $item, ['is_completed' => true]);
                }
            }
        };

        $this->actAs($manager, 4);
        $addChecklist('Launch customer self-service portal', [
            'Release notes drafted' => true,
            'Rollback plan reviewed' => true,
            'Support team briefed' => false,
            'Status page announcement scheduled' => false,
        ]);
        $addChecklist('Customer UAT sign-off', [
            'Prepare UAT scripts' => true,
            'Book the client session' => false,
            'Collect sign-off email' => false,
        ]);
        $this->actAs($member, 3);
        $addChecklist('Fix flaky login test on CI', [
            'Reproduce locally with the CI seed' => true,
            'Add retry diagnostics to the test' => false,
        ]);
        $this->actAs($admin, 3);
        $addChecklist('Quarterly security patching for production servers', [
            'Patch staging' => true,
            'Patch production web servers' => true,
            'Patch database servers' => false,
            'Run vulnerability scan' => false,
        ]);

        $block = fn (string $title, string $blocker) => $dependencies->addDependency($task($title), $task($blocker)->id);
        $this->actAs($manager, 2);
        $block('Customer UAT sign-off', 'Build ticket tracking API');
        $block('Customer UAT sign-off', 'Write API contract tests');
        $block('Write API contract tests', 'Design login and SSO screens');
        $this->actAs($admin, 2);
        $block('Renew SSL certificates', 'Quarterly security patching for production servers');
        $block('Set up staging monitoring alerts', 'Quarterly security patching for production servers');
    }

    /**
     * Increment 1.4 walk-through data: templates, a task created from one and
     * a duplicate. Skipped once the demo templates exist.
     */
    private function addTemplatesAndCopies(User $admin): void
    {
        $company = Company::where('name', self::COMPANY_NAME)->firstOrFail();
        if (TaskTemplate::withoutGlobalScopes()->where('name', 'Monthly security patching (Demo)')->exists()) {
            $this->command?->info('Template and duplicate demo data already exists.');

            return;
        }

        $templates = app(TaskTemplateService::class);
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $operations = Department::where('company_id', $company->id)->where('name', 'Operations')->firstOrFail();

        $this->actAs($admin, 4);
        $templates->storeTaskTemplate([
            'company_id' => $company->id,
            'name' => 'Monthly security patching (Demo)',
            'description' => 'Use on the first Monday of every month.',
            'task_title' => 'Monthly security patching',
            'acceptance_criteria' => "All hosts patched\nScanner shows no critical CVEs",
            'priority' => Task::PRIORITY_HIGH,
            'estimate_minutes' => 8 * 60,
            'due_in_days' => 5,
            'tags' => ['security', 'infra'],
            'checklist' => ['Patch staging', 'Patch production web servers', 'Patch database servers', 'Run vulnerability scan'],
            'subtasks' => [['title' => 'Announce the maintenance window', 'priority' => Task::PRIORITY_MEDIUM, 'due_in_days' => 1]],
            'is_active' => true,
        ]);
        $onboarding = $templates->storeTaskTemplate([
            'company_id' => null,
            'name' => 'New joiner onboarding (Demo)',
            'description' => 'Shared by every company. Covers the first week of a new joiner.',
            'task_title' => 'Onboard new joiner',
            'priority' => Task::PRIORITY_MEDIUM,
            'estimate_minutes' => 6 * 60,
            'due_in_days' => 7,
            'tags' => ['hr', 'onboarding'],
            'checklist' => ['Order laptop', 'Create accounts', 'Share the handbook'],
            'subtasks' => [
                ['title' => 'Book the induction session', 'priority' => Task::PRIORITY_MEDIUM, 'due_in_days' => 2],
                ['title' => 'Assign an onboarding buddy', 'priority' => Task::PRIORITY_LOW, 'due_in_days' => 1],
            ],
            'is_active' => true,
        ]);

        $this->actAs($admin, 2);
        $draft = $templates->draftFromTemplate($onboarding, $company->id);
        unset($draft['template_name']);
        $this->tasks->storeTask([
            ...$draft,
            'title' => 'Onboard Nadia Rahman (support engineer)',
            'branch_id' => $operations->branch_id,
            'department_id' => $operations->id,
            'assignee_id' => $this->people['sadia']->id ?? Employee::where('code', 'DEMO-SADIA')->value('id'),
        ]);

        $this->actAs($member, 1);
        $this->tasks->duplicateTask(
            Task::withoutGlobalScopes()->where('company_id', $company->id)->where('title', 'Fix flaky login test on CI')->firstOrFail(),
            ['title' => 'Fix flaky checkout test on CI', 'include_checklist' => true, 'include_tags' => true, 'include_assignees' => true]
        );
    }

    /**
     * Increment 1.5 walk-through data: a weekly report on schedule with past
     * occurrences, and a monthly rotation created on completion.
     */
    private function addRecurringSeries(User $admin): void
    {
        $company = Company::where('name', self::COMPANY_NAME)->firstOrFail();
        if (Task::withoutGlobalScopes()->where('company_id', $company->id)->where('title', 'Publish weekly engineering status report')->exists()) {
            $this->command?->info('Recurring task demo data already exists.');

            return;
        }

        $recurrences = app(TaskRecurrenceService::class);
        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $engineering = Department::where('company_id', $company->id)->where('name', 'Engineering')->firstOrFail();
        $rahim = Employee::where('code', 'DEMO-RAHIM')->firstOrFail();
        $karim = Employee::where('code', 'DEMO-KARIM')->firstOrFail();
        $firstMonday = $this->today->startOfWeek()->subWeeks(3);
        $daysAgo = fn (CarbonImmutable $date) => (int) $date->diffInDays($this->today);

        $this->actAs($manager, $daysAgo($firstMonday));
        $report = $this->tasks->storeTask([
            'company_id' => $company->id,
            'branch_id' => $engineering->branch_id,
            'department_id' => $engineering->id,
            'title' => 'Publish weekly engineering status report',
            'description' => 'Summarise progress, risks and next week\'s focus for leadership.',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $rahim->id,
            'start_date' => $firstMonday->toDateString(),
            'due_date' => $firstMonday->addDay()->toDateString(),
            'estimate_minutes' => 90,
            'tags' => ['reporting'],
            'checklist' => ['Collect team updates', 'Update the risk list', 'Send to leadership'],
        ]);
        $recurrences->setRecurrence($report, [
            'frequency' => 'weekly', 'interval' => 1, 'weekdays' => [1], 'timezone' => 'Asia/Dhaka',
            'end_type' => 'never', 'generate_when' => 'schedule', 'lead_days' => 0,
        ]);

        foreach ([0, 1, 2, 3] as $week) {
            $monday = $firstMonday->addWeeks($week);
            $this->actAs($manager, $daysAgo($monday));
            $recurrences->generateDue();
            if ($week < 3) {
                $occurrence = Task::withoutGlobalScopes()->where('recurrence_id', $report->refresh()->recurrence_id)->whereDate('occurrence_date', $monday)->first();
                $occurrence->checklistItems()->update(['is_completed' => true, 'completed_at' => now(), 'completed_by' => $manager->id]);
                $this->actAs($manager, $daysAgo($monday->addDay()));
                $this->transition($occurrence, 'done');
            }
        }

        $this->actAs($manager, 10);
        $rotation = $this->tasks->storeTask([
            'company_id' => $company->id,
            'branch_id' => $engineering->branch_id,
            'department_id' => $engineering->id,
            'title' => 'Rotate the on-call schedule',
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $karim->id,
            'start_date' => $this->day(-10),
            'due_date' => $this->day(-8),
            'tags' => ['ops'],
        ]);
        $recurrences->setRecurrence($rotation, [
            'frequency' => 'monthly', 'interval' => 1, 'month_day' => (int) $this->today->subDays(10)->day, 'timezone' => 'Asia/Dhaka',
            'end_type' => 'count', 'max_occurrences' => 12, 'generate_when' => 'completion',
        ]);
    }

    /**
     * Quick-create walk-through data: a task whose people come from two
     * departments (so it has two organization units) and a subtask the
     * assignee added under their own task.
     */
    private function addCrossTeamWork(): void
    {
        $company = Company::where('name', self::COMPANY_NAME)->firstOrFail();
        if (Task::withoutGlobalScopes()->where('company_id', $company->id)->where('title', 'Announce the customer portal launch')->exists()) {
            $this->command?->info('Cross-team demo data already exists.');

            return;
        }

        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->firstOrFail();

        $this->actAs($manager, 2);
        $this->tasks->storeTask([
            'title' => 'Announce the customer portal launch',
            'description' => 'Release notes, status page post and an email to key customers.',
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $person('nusrat')->id,
            'member_ids' => [$person('tanvir')->id],
            'due_date' => $this->day(6),
        ]);

        $this->actAs($member, 1);
        $parent = Task::withoutGlobalScopes()->where('company_id', $company->id)->where('title', 'Fix flaky checkout test on CI')->firstOrFail();
        $this->tasks->createSubtask($parent, [
            'title' => 'Quarantine the flaky test until it is fixed',
            'assignee_id' => $person('farhana')->id,
            'due_date' => $this->day(1),
        ]);
    }

    /**
     * The manager reviews the developer's work: one task waits for review, one
     * was sent back with a note and one was approved.
     */
    private function addReviewFlow(): void
    {
        $company = Company::where('name', self::COMPANY_NAME)->firstOrFail();
        if (Task::withoutGlobalScopes()->where('company_id', $company->id)->where('title', 'Write the deployment runbook')->exists()) {
            $this->command?->info('Review demo data already exists.');

            return;
        }

        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $reviewed = function (string $title, string $description, int $dueDay) use ($manager, $member) {
            $this->actAs($manager, 6);
            $task = $this->tasks->storeTask([
                'title' => $title,
                'description' => $description,
                'priority' => Task::PRIORITY_HIGH,
                'assignee_id' => $member->employee_id,
                'reviewer_id' => $manager->employee_id,
                'due_date' => $this->day($dueDay),
            ]);

            $this->actAs($member, 4);
            $this->transition($task, TaskStatus::CATEGORY_IN_PROGRESS);
            $this->actAs($member, 2);

            return $this->transition($task, TaskStatus::CATEGORY_REVIEW);
        };

        $reviewed('Write the deployment runbook', 'Step-by-step release and rollback guide for the portal.', 3);

        $docs = $reviewed('Update the API rate limit docs', 'Document the new per-client limits and the 429 response.', 2);
        $this->actAs($manager, 1);
        $this->tasks->reviewTask($docs->refresh(), [
            'outcome' => 'changes_requested',
            'note' => "Add an example of the Retry-After header.\nMention the limits for partner clients too.",
        ]);

        $password = $reviewed('Rotate the staging database password', 'Rotate the password and update the deploy secrets.', -1);
        $this->actAs($manager, 1);
        $this->tasks->reviewTask($password->refresh(), ['outcome' => 'approved', 'note' => 'Checked the new secret in the vault.']);
    }

    private function subtask(Task $parent, string $title, Employee $assignee, int $startDay, int $dueDay, int $priority, int $estimate): Task
    {
        return $this->tasks->storeTask([
            'company_id' => $parent->company_id,
            'branch_id' => $parent->branch_id,
            'department_id' => $parent->department_id,
            'team_id' => $parent->team_id,
            'parent_id' => $parent->id,
            'title' => $title,
            'priority' => $priority,
            'assignee_id' => $assignee->id,
            'start_date' => $this->day($startDay),
            'due_date' => $this->day($dueDay),
            'estimate_minutes' => $estimate,
        ]);
    }

    private function transition(Task $task, string $category, ?string $reason = null): Task
    {
        return $this->tasks->transitionTask($task->refresh(), [
            'task_status_id' => $this->statusIds[$category],
            'reason' => $reason,
        ]);
    }

    private function update(Task $task, array $changes): Task
    {
        return $this->tasks->applyChanges($task, $changes);
    }

    /**
     * Act as the user at a moment some days ago, so timestamps and history read naturally.
     */
    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(9 + ($daysAgo % 8), 15 + ($daysAgo % 40));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
