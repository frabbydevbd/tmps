<?php

namespace Database\Factories\Organization;

use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization\Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Department::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'branch_id' => null,
            'name' => $this->faker->unique()->words(2, true) . ' Department',
            'code' => $this->faker->unique()->bothify('DEPT-####'),
            'remark' => $this->faker->optional()->sentence(),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the department belongs to a branch of its company.
     */
    public function withBranch(): static
    {
        return $this->state(function (array $attributes) {
            $companyId = $attributes['company_id'] instanceof Company
                ? $attributes['company_id']->id
                : $attributes['company_id'];

            return [
                'branch_id' => Branch::factory()->create(['company_id' => $companyId])->id,
            ];
        });
    }

    /**
     * Indicate that the department is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
