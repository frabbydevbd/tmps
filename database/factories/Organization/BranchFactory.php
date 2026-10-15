<?php

namespace Database\Factories\Organization;

use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization\Branch>
 */
class BranchFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Branch::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => $this->faker->unique()->company() . ' Branch',
            'code' => $this->faker->unique()->bothify('BR-####'),
            'address_line_one' => $this->faker->streetAddress(),
            'address_line_two' => $this->faker->secondaryAddress(),
            'city' => $this->faker->city(),
            'state' => $this->faker->state(),
            'postal_code' => $this->faker->postcode(),
            'country' => $this->faker->country(),
            'is_head_office' => false,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the branch is the head office.
     */
    public function headOffice(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_head_office' => true,
        ]);
    }

    /**
     * Indicate that the branch is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
