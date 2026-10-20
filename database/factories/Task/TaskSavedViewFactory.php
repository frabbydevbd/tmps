<?php

namespace Database\Factories\Task;

use App\Models\Task\TaskSavedView;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskSavedView>
 */
class TaskSavedViewFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TaskSavedView::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => $this->faker->unique()->words(2, true),
            'layout' => 'list',
            'group_by' => null,
            'filters' => ['priority' => 4],
        ];
    }
}
