<?php

namespace Database\Factories\Organization;

use App\Models\Organization\Company;
use App\Models\Organization\Designation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization\Designation>
 */
class DesignationFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Designation::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => $this->faker->unique()->jobTitle(),
            'code' => $this->faker->unique()->bothify('DSG-####'),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the designation is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
