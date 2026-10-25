<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Walk-through data for local development and demos. Not part of
 * DatabaseSeeder; run with `php artisan db:seed --class=DemoDataSeeder`.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be seeded in production.');
        }

        $this->call([
            TaskStatusSeeder::class,
            TaskDemoSeeder::class,
            ProjectDemoSeeder::class,
            TaskViewDemoSeeder::class,
            TimeEntryDemoSeeder::class,
            MyWorkDemoSeeder::class,
            MeetingDemoSeeder::class,
            MeetingPreparationDemoSeeder::class,
            MeetingMinutesDemoSeeder::class,
            CollaborationDemoSeeder::class,
            PortfolioDemoSeeder::class,
            TimesheetDemoSeeder::class,
            SharedViewDemoSeeder::class,
            ReportDemoSeeder::class,
            FollowUpDemoSeeder::class,
            InsightDemoSeeder::class,
            MeetingRequestDemoSeeder::class,
        ]);
    }
}
