<?php

namespace Database\Factories\Employee;

use App\Models\Configaration\Gender;
use App\Models\Employee\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Employee::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = $this->faker->firstName();
        $lastName = $this->faker->lastName();

        return [
            'code' => $this->faker->unique()->numerify('EMP-#####'),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $this->faker->unique()->safeEmail(),
            'gender_id' => Gender::factory(),
            'date_of_birth' => $this->faker->date(),
            'joining_at' => now()->toDateString(),
            'is_active' => true,
            'is_auth' => false,
        ];
    }

    /**
     * Indicate that the employee should be granted system access.
     */
    public function withAuth(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_auth' => true,
        ]);
    }

    /**
     * Indicate that the employee is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
