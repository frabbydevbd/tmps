<?php

namespace Database\Factories\Workload;

use App\Models\Employee\Employee;
use App\Models\Workload\EmployeeCapacity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeCapacity>
 */
class EmployeeCapacityFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = EmployeeCapacity::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'effective_from' => today()->subMonth()->toDateString(),
            'daily_minutes' => 480,
            'working_days' => [6, 7, 1, 2, 3, 4],
            'note' => null,
        ];
    }
}
