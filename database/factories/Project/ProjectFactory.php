<?php

namespace Database\Factories\Project;

use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Project::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->words(3, true)),
            'description' => $this->faker->optional()->sentence(),
            'company_id' => Company::factory(),
            'manager_id' => fn (array $attributes) => Employee::factory()->create(['company_id' => $attributes['company_id']])->id,
            'status' => Project::STATUS_ACTIVE,
            'planned_start_date' => now()->subWeek()->toDateString(),
            'planned_end_date' => now()->addMonth()->toDateString(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Project $project) {
            if (! $project->code) {
                $project->forceFill(['code' => Project::codeFor($project->id)])->saveQuietly();
            }
        });
    }

    /**
     * Attribute the project to a creator other than the authenticated user.
     */
    public function createdBy(User $user): static
    {
        return $this->afterCreating(function (Project $project) use ($user) {
            $project->forceFill(['created_by' => $user->id])->saveQuietly();
        });
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()]);
    }
}
