<?php

namespace Database\Factories\Project;

use App\Models\Project\Project;
use App\Models\Project\ProjectDeliverable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectDeliverable>
 */
class ProjectDeliverableFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = ProjectDeliverable::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => ucfirst($this->faker->words(3, true)),
            'status' => ProjectDeliverable::STATUS_PLANNED,
            'due_date' => now()->addWeeks(2)->toDateString(),
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
