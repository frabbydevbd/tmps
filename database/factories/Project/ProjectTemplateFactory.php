<?php

namespace Database\Factories\Project;

use App\Models\Project\ProjectTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectTemplate>
 */
class ProjectTemplateFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = ProjectTemplate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => null,
            'name' => ucfirst($this->faker->unique()->words(3, true)),
            'structure' => [
                'duration_days' => 30,
                'milestones' => [['key' => 'm1', 'name' => 'Kick-off', 'description' => null, 'offset_days' => 3]],
                'deliverables' => [['name' => 'Project charter', 'description' => null, 'milestone_key' => 'm1', 'offset_days' => 3]],
                'tasks' => [[
                    'title' => 'Hold the kick-off meeting',
                    'description' => null,
                    'acceptance_criteria' => null,
                    'priority' => 2,
                    'estimate_minutes' => 120,
                    'story_points' => null,
                    'milestone_key' => 'm1',
                    'start_offset' => 0,
                    'due_offset' => 3,
                    'checklist' => ['Send the agenda'],
                    'subtasks' => [['title' => 'Book a room', 'priority' => 2, 'estimate_minutes' => null, 'due_offset' => 1]],
                ]],
            ],
            'is_active' => true,
        ];
    }
}
