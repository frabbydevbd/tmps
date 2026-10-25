<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use App\Models\Project\ProjectTemplate;
use App\Models\User;
use App\Services\Project\ProjectBudgetService;
use App\Services\Project\ProjectDeliverableService;
use App\Services\Project\ProjectDependencyService;
use App\Services\Project\ProjectTemplateService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Portfolio walk-through on top of the project and collaboration demos:
 * deliverables in every state, budgets with costs (one project over
 * budget), a dependency on a late project and a saved template. Each part
 * is added once. Needs CollaborationDemoSeeder first.
 */
class PortfolioDemoSeeder extends Seeder
{
    private CarbonImmutable $today;

    public function run(): void
    {
        $projects = Project::whereIn('name', ['Customer self-service portal', 'CI reliability', 'Company website refresh', 'Infrastructure hardening'])
            ->get()->keyBy('name');
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $member = User::where('email', 'demo.member@tmps.test')->first();
        if ($projects->count() < 4 || ! $manager || ! $member) {
            $this->command?->error('Run ProjectDemoSeeder and CollaborationDemoSeeder first.');

            return;
        }

        $this->today = CarbonImmutable::today();
        $this->grantRoles();

        DB::transaction(function () use ($projects, $manager, $member) {
            $this->seedDeliverables($projects['Customer self-service portal'], $manager, $member);
            $this->seedBudgets($projects, $manager, $member);
            $this->seedDependencies($projects, $manager);
            $this->seedTemplate($projects['Customer self-service portal'], $manager);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Portfolio demo data ready:');
        $this->command?->line('  Portfolio (menu): health for every project, filter by health/status/department');
        $this->command?->line('  "Customer self-service portal" → Plan: deliverables accepted, submitted and late; Budget tab with costs');
        $this->command?->line('  "CI reliability" is over budget; "Company website refresh" waits on it, so it is at risk');
        $this->command?->line('  Project Templates (menu): "Customer portal launch" saved from the portal project');
    }

    /**
     * Demo managers see budgets and templates; admins (who manage task
     * statuses) manage them too.
     */
    private function grantRoles(): void
    {
        $grants = [
            'Demo Task Manager' => ['project-budget.access', 'project-budget.edit', 'project-template.access', 'project-template.create'],
            'Demo Task Member' => ['project-budget.access', 'project-budget.edit', 'project-template.access'],
        ];
        foreach ($grants as $roleName => $slugs) {
            Role::where('name', $roleName)->get()->each(fn (Role $role) => $this->grant($role, $slugs));
        }

        $adminSlugs = Permission::where('slug', 'like', 'project-budget.%')->orWhere('slug', 'like', 'project-template.%')->pluck('slug')->all();
        Role::whereHas('permissions', fn ($query) => $query->where('slug', 'task-status.edit'))->get()
            ->each(fn (Role $role) => $this->grant($role, $adminSlugs));
    }

    /**
     * @param  array<int, string>  $slugs
     */
    private function grant(Role $role, array $slugs): void
    {
        $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $slugs)->pluck('id'));
        cache()->forget("role:{$role->id}:permissions");
    }

    private function seedDeliverables(Project $portal, User $manager, User $member): void
    {
        if ($portal->deliverables()->exists()) {
            return;
        }

        $service = app(ProjectDeliverableService::class);
        $milestones = $portal->milestones()->get()->keyBy('name');
        $karim = Employee::where('code', 'DEMO-KARIM')->value('id');
        $nusrat = Employee::where('code', 'DEMO-NUSRAT')->value('id');

        $this->actAs($manager, 24);
        $styleGuide = $service->storeDeliverable($portal, [
            'name' => 'Portal style guide', 'milestone_id' => $milestones['Design sign-off']->id ?? null,
            'owner_id' => $nusrat, 'due_date' => $this->day(-19), 'description' => 'Colours, type and components for every portal screen.',
        ]);
        $uat = $service->storeDeliverable($portal, [
            'name' => 'Beta UAT report', 'milestone_id' => $milestones['Beta release']->id ?? null,
            'owner_id' => $karim, 'due_date' => $this->day(3), 'description' => 'Test results signed off by support.',
        ]);
        $runbook = $service->storeDeliverable($portal, [
            'name' => 'Operations runbook', 'milestone_id' => $milestones['Beta release']->id ?? null,
            'owner_id' => $karim, 'due_date' => $this->day(-1),
        ]);
        $service->storeDeliverable($portal, [
            'name' => 'Launch announcement pack', 'milestone_id' => $milestones['Public launch']->id ?? null,
            'due_date' => $this->day(13),
        ]);

        $this->actAs($manager, 20);
        $service->changeStatus($portal, $styleGuide, ['status' => ProjectDeliverable::STATUS_SUBMITTED]);
        $service->changeStatus($portal, $styleGuide->refresh(), ['status' => ProjectDeliverable::STATUS_ACCEPTED]);

        $this->actAs($member, 4);
        $service->changeStatus($portal, $runbook, ['status' => ProjectDeliverable::STATUS_IN_PROGRESS]);
        $service->changeStatus($portal, $uat, ['status' => ProjectDeliverable::STATUS_SUBMITTED]);
        $this->actAs($manager, 3);
        $service->changeStatus($portal, $uat->refresh(), ['status' => ProjectDeliverable::STATUS_REJECTED, 'note' => 'Add the results for the invoice download tests.']);
        $this->actAs($member, 1);
        $service->changeStatus($portal, $uat->refresh(), ['status' => ProjectDeliverable::STATUS_SUBMITTED]);
    }

    /**
     * @param  Collection<string, Project>  $projects
     */
    private function seedBudgets($projects, User $manager, User $member): void
    {
        $portal = $projects['Customer self-service portal'];
        $ci = $projects['CI reliability'];
        if ($portal->budget_amount !== null || $ci->costEntries()->exists()) {
            return;
        }

        $budget = app(ProjectBudgetService::class);
        $this->actAs($manager, 30);
        $budget->updateBudget($portal, ['budget_amount' => 1500000, 'currency' => 'BDT']);
        $costs = [
            [25, 'labour', 'UX contractor — design sprint', 420000],
            [18, 'software', 'Identity provider licence (annual)', 180000],
            [9, 'services', 'Penetration test before beta', 150000],
            [2, 'hardware', 'Staging server upgrade', 65000],
        ];
        foreach ($costs as [$daysAgo, $category, $description, $amount]) {
            $this->actAs($manager, $daysAgo);
            $budget->storeCost($portal, ['category' => $category, 'description' => $description, 'amount' => $amount, 'incurred_on' => $this->day(-$daysAgo)]);
        }

        $this->actAs($member, 15);
        $ciBudget = app(ProjectBudgetService::class);
        $ciBudget->updateBudget($ci, ['budget_amount' => 200000, 'currency' => 'BDT']);
        foreach ([[14, 'services', 'Faster CI runners (3 months)', 160000], [4, 'labour', 'Contractor to fix flaky tests', 95000]] as [$daysAgo, $category, $description, $amount]) {
            $this->actAs($member, $daysAgo);
            $ciBudget->storeCost($ci, ['category' => $category, 'description' => $description, 'amount' => $amount, 'incurred_on' => $this->day(-$daysAgo)]);
        }
    }

    /**
     * @param  Collection<string, Project>  $projects
     */
    private function seedDependencies($projects, User $manager): void
    {
        $website = $projects['Company website refresh'];
        if (DB::table('project_dependencies')->where('project_id', $website->id)->exists()) {
            return;
        }

        $dependencies = app(ProjectDependencyService::class);
        $this->actAs($manager, 2);
        $dependencies->addDependency($website, $projects['CI reliability']->id, 'The new site ships through the main pipeline.');
        // Infrastructure hardening is an Operations project the demo logins cannot see.
        $admin = User::whereHas('role.permissions', fn ($query) => $query->where('slug', 'all.project.access'))->first();
        if ($admin) {
            $this->actAs($admin, 2);
            $dependencies->addDependency($projects['Customer self-service portal'], $projects['Infrastructure hardening']->id, 'Production certificates and monitoring must be ready.');
        }
    }

    private function seedTemplate(Project $portal, User $manager): void
    {
        if (ProjectTemplate::withoutGlobalScopes()->where('name', 'Customer portal launch')->exists()) {
            return;
        }

        $this->actAs($manager, 1);
        app(ProjectTemplateService::class)->saveAsTemplate($portal, [
            'name' => 'Customer portal launch',
            'description' => 'Design sign-off, beta and public launch with their deliverables and the usual tasks.',
            'company_id' => $portal->company_id,
        ]);
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(11 + ($daysAgo % 6), 5 + ($daysAgo % 50));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
