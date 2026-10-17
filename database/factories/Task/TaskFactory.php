<?php

namespace Database\Factories\Task;

use App\Models\Organization\Company;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Task::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->optional()->paragraph(),
            'company_id' => Company::factory(),
            'task_status_id' => fn () => TaskStatus::where('is_default', true)->value('id')
                ?? TaskStatus::factory()->default()->create()->id,
            'priority' => Task::PRIORITY_MEDIUM,
            'start_date' => now()->toDateString(),
            'due_date' => now()->addWeek()->toDateString(),
            'estimate_minutes' => $this->faker->optional()->numberBetween(30, 960),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Task $task) {
            if (! $task->code) {
                $task->forceFill(['code' => Task::codeFor($task->id)])->saveQuietly();
            }
        });
    }

    /**
     * Attribute the task to a creator other than the authenticated user.
     */
    public function createdBy(User $user): static
    {
        return $this->afterCreating(function (Task $task) use ($user) {
            $task->forceFill(['created_by' => $user->id])->saveQuietly();
        });
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()]);
    }
}
