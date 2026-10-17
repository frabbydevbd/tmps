<?php

namespace Database\Factories\Task;

use App\Models\Task\Task;
use App\Models\Task\TaskTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskTemplate>
 */
class TaskTemplateFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TaskTemplate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => null,
            'name' => $this->faker->unique()->words(3, true).' template',
            'task_title' => $this->faker->sentence(4),
            'priority' => Task::PRIORITY_MEDIUM,
            'estimate_minutes' => 120,
            'due_in_days' => 5,
            'tags' => ['onboarding'],
            'checklist' => ['Prepare', 'Review'],
            'subtasks' => [['title' => 'First step', 'priority' => Task::PRIORITY_HIGH, 'estimate_minutes' => 60, 'due_in_days' => 2]],
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
