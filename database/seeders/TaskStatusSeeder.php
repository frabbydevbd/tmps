<?php

namespace Database\Seeders;

use App\Models\Task\TaskStatus;
use Illuminate\Database\Seeder;

class TaskStatusSeeder extends Seeder
{
    /**
     * Seed the default task workflow. Existing statuses are left untouched.
     */
    public function run(): void
    {
        $statuses = [
            ['name' => 'To Do', 'category' => TaskStatus::CATEGORY_TODO, 'color' => '#808390', 'is_default' => true],
            ['name' => 'In Progress', 'category' => TaskStatus::CATEGORY_IN_PROGRESS, 'color' => '#00BAD1'],
            ['name' => 'In Review', 'category' => TaskStatus::CATEGORY_REVIEW, 'color' => '#FF9F43'],
            ['name' => 'Done', 'category' => TaskStatus::CATEGORY_DONE, 'color' => '#28C76F'],
            ['name' => 'Cancelled', 'category' => TaskStatus::CATEGORY_CANCELLED, 'color' => '#FF4C51'],
        ];

        foreach ($statuses as $order => $status) {
            TaskStatus::firstOrCreate(['name' => $status['name']], [
                ...$status,
                'display_order' => $order + 1,
                'is_default' => $status['is_default'] ?? false,
            ]);
        }
    }
}
