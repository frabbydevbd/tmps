<?php

namespace Database\Factories\TimeTracking;

use App\Models\Employee\Employee;
use App\Models\Task\Task;
use App\Models\TimeTracking\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TimeEntry::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'task_id' => Task::factory(),
            'project_id' => null,
            'work_date' => today()->toDateString(),
            'minutes' => $this->faker->randomElement([30, 60, 90, 120, 240]),
            'is_billable' => $this->faker->boolean(),
            'description' => $this->faker->optional()->sentence(),
        ];
    }
}
