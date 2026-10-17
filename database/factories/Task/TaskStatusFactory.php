<?php

namespace Database\Factories\Task;

use App\Models\Task\TaskStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskStatus>
 */
class TaskStatusFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TaskStatus::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true).' Status',
            'category' => TaskStatus::CATEGORY_TODO,
            'color' => $this->faker->hexColor(),
            'display_order' => 0,
            'is_default' => false,
            'is_active' => true,
        ];
    }

    public function category(string $category): static
    {
        return $this->state(fn (array $attributes) => ['category' => $category]);
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes) => ['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
