<?php

namespace Database\Seeders;

use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\User;
use App\Services\Project\ProjectMilestoneService;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Collaboration walk-through on top of the project demo data: milestones on
 * the portal and CI projects with tasks linked to them. Each part is added
 * once, so re-running is a no-op and existing demo databases can catch up.
 * Needs ProjectDemoSeeder first.
 */
class CollaborationDemoSeeder extends Seeder
{
    private CarbonImmutable $today;

    public function run(): void
    {
        $portal = Project::where('name', 'Customer self-service portal')->first();
        $ci = Project::where('name', 'CI reliability')->first();
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $member = User::where('email', 'demo.member@tmps.test')->first();
        if (! $portal || ! $ci || ! $manager || ! $member) {
            $this->command?->error('Run ProjectDemoSeeder first.');

            return;
        }

        $this->today = CarbonImmutable::today();

        DB::transaction(function () use ($portal, $ci, $manager, $member) {
            $this->seedMilestones($portal, $ci, $manager, $member);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Collaboration demo data ready:');
        $this->command?->line('  "Customer self-service portal" → Milestones tab: one done, one due soon, one later');
        $this->command?->line('  "CI reliability" has a milestone past its target date, so its health shows it');
    }

    private function seedMilestones(Project $portal, Project $ci, User $manager, User $member): void
    {
        if (ProjectMilestone::whereIn('project_id', [$portal->id, $ci->id])->exists()) {
            return;
        }

        $milestones = app(ProjectMilestoneService::class);

        $this->actAs($manager, 26);
        $design = $milestones->storeMilestone($portal, [
            'name' => 'Design sign-off',
            'description' => 'Screens and flows approved by support and sales.',
            'due_date' => $this->day(-18),
        ]);
        $beta = $milestones->storeMilestone($portal, [
            'name' => 'Beta release',
            'description' => 'Invite ten friendly customers to try the portal.',
            'due_date' => $this->day(4),
        ]);
        $launch = $milestones->storeMilestone($portal, [
            'name' => 'Public launch',
            'description' => 'Every customer can log in; the launch is announced.',
            'due_date' => $this->day(14),
        ]);
        $this->actAs($manager, 18);
        $milestones->updateMilestone($portal, $design, ['is_completed' => true]);

        $this->actAs($manager, 12);
        $this->link($portal, $beta, ['Launch customer self-service portal', 'Write the deployment runbook']);
        $this->link($portal, $launch, ['Announce the customer portal launch']);

        $this->actAs($member, 16);
        $green = $milestones->storeMilestone($ci, [
            'name' => 'Pipeline green for a week',
            'due_date' => $this->day(-2),
        ]);
        $this->link($ci, $green, ['Fix flaky checkout test on CI', 'Fix flaky login test on CI']);
    }

    /**
     * Put the named top-level tasks of the project, and their subtasks, on the milestone.
     *
     * @param  array<int, string>  $titles
     */
    private function link(Project $project, ProjectMilestone $milestone, array $titles): void
    {
        $tasks = app(TaskService::class);
        foreach ($titles as $title) {
            $task = Task::where('project_id', $project->id)->where('title', $title)->whereNull('parent_id')->first();
            if (! $task) {
                continue;
            }

            $task->isArchived()
                ? $task->forceFill(['milestone_id' => $milestone->id])->saveQuietly()
                : $tasks->applyChanges($task, ['milestone_id' => $milestone->id]);
            // IDs are read first: MySQL cannot update tasks from a subquery on tasks.
            $childIds = Task::where('parent_id', $task->id)->pluck('id');
            Task::whereIn('id', $childIds)->update(['milestone_id' => $milestone->id]);
        }
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(10 + ($daysAgo % 7), 15 + ($daysAgo % 40));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
