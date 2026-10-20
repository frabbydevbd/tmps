<?php

namespace Database\Seeders;

use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskSavedView;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Saved views for the demo logins, so the board, timeline and grouped list
 * can be opened from the "Views" menu. Needs TaskDemoSeeder and
 * ProjectDemoSeeder first. Re-running keeps existing views.
 */
class TaskViewDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $member = User::where('email', 'demo.member@tmps.test')->first();
        if (! $manager || ! $member) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }

        $portalId = Project::where('name', 'Customer self-service portal')->value('id');

        $views = [
            [$manager, 'Team board', 'board', null, []],
            [$manager, 'Everything by status', 'list', 'status', []],
            [$manager, 'Who is doing what', 'list', 'assignee', []],
            [$manager, 'Urgent and high', 'board', null, ['priority' => Task::PRIORITY_URGENT]],
            [$manager, 'Portal plan', 'timeline', null, array_filter(['project_id' => $portalId])],
            [$member, 'My work board', 'board', null, ['involvement' => 'assigned']],
            [$member, 'My schedule', 'timeline', null, ['involvement' => 'assigned']],
        ];

        foreach ($views as [$user, $name, $layout, $groupBy, $filters]) {
            TaskSavedView::firstOrCreate(
                ['user_id' => $user->id, 'name' => $name],
                ['layout' => $layout, 'group_by' => $groupBy, 'filters' => $filters],
            );
        }

        $this->command?->info('Saved views ready: open Tasks → Views as demo.manager or demo.member.');
    }
}
