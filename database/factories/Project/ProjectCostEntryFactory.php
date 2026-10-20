<?php

namespace Database\Factories\Project;

use App\Models\Project\Project;
use App\Models\Project\ProjectCostEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectCostEntry>
 */
class ProjectCostEntryFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = ProjectCostEntry::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'category' => 'software',
            'description' => ucfirst($this->faker->words(3, true)),
            'amount' => $this->faker->randomFloat(2, 100, 5000),
            'incurred_on' => now()->subDays(3)->toDateString(),
        ];
    }
}
