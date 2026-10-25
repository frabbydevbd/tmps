<?php

namespace Database\Seeders;

use App\Models\Project\ProjectMilestone;
use App\Models\Report\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Report walk-through on top of the project demos: one milestone whose target
 * already moved once (so the milestone report shows slip) and two scheduled
 * report emails for the manager. Each part is added once.
 */
class ReportDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        if (! $manager) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }

        // The target moved a week; recorded as history, not as a new edit.
        $milestone = ProjectMilestone::where('name', 'Pipeline green for a week')->whereNotNull('due_date')->first();
        if ($milestone && $milestone->reschedule_count === 0) {
            $milestone->forceFill([
                'original_due_date' => CarbonImmutable::parse($milestone->due_date)->subWeek()->toDateString(),
                'reschedule_count' => 1,
            ])->saveQuietly();
        }

        $schedules = [
            ['name' => 'Monday task summary', 'report' => 'tasks', 'period' => 'last_week', 'frequency' => 'weekly', 'weekday' => 1, 'month_day' => null],
            ['name' => 'Month-end milestones', 'report' => 'milestones', 'period' => 'last_month', 'frequency' => 'monthly', 'weekday' => null, 'month_day' => 1],
        ];
        foreach ($schedules as $attributes) {
            if (ReportSchedule::where('user_id', $manager->id)->where('name', $attributes['name'])->exists()) {
                continue;
            }
            $schedule = new ReportSchedule([...$attributes, 'user_id' => $manager->id, 'send_time' => '09:00', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
            $schedule->next_run_at = $schedule->nextRunAfter(CarbonImmutable::now());
            $schedule->save();
        }

        $this->command?->info('Report demo data ready:');
        $this->command?->line('  Reports → Milestones: "Pipeline green for a week" is overdue and its target already moved once');
        $this->command?->line('  Reports → Schedules (demo.manager@tmps.test): a weekly task summary and a month-end milestone report');
    }
}
