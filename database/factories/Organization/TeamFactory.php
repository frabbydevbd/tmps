<?php

namespace Database\Factories\Organization;

use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization\Team>
 */
class TeamFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Team::class;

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
            'department_id' => null,
            'name' => $this->faker->unique()->words(2, true) . ' Team',
            'code' => $this->faker->unique()->bothify('TEAM-####'),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the team belongs to a branch of its company.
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
     * Indicate that the team belongs to a department of its company.
     */
    public function withDepartment(): static
    {
        return $this->state(function (array $attributes) {
            $companyId = $attributes['company_id'] instanceof Company
                ? $attributes['company_id']->id
                : $attributes['company_id'];

            return [
                'department_id' => Department::factory()->create(['company_id' => $companyId])->id,
            ];
        });
    }

    /**
     * Indicate that the team is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
