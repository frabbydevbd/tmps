<?php

namespace Database\Factories\Organization;

use App\Models\Organization\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization\Company>
 */
class CompanyFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Company::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->company(),
            'legal_name' => $this->faker->company() . ' ' . $this->faker->companySuffix(),
            'registration_number' => $this->faker->unique()->numerify('REG-########'),
            'tax_id' => $this->faker->unique()->numerify('TAX-########'),
            'industry' => $this->faker->randomElement(['Technology', 'Manufacturing', 'Finance', 'Healthcare', 'Retail']),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the company is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
