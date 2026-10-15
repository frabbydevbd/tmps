<?php

namespace Database\Factories\Configaration;

use App\Models\Configaration\Gender;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Configaration\Gender>
 */
class GenderFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Gender::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true) . ' Gender',
            'description' => $this->faker->optional()->sentence(),
            'display_order' => 0,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the gender is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
