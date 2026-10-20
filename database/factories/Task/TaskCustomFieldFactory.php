<?php

namespace Database\Factories\Task;

use App\Models\Task\TaskCustomField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskCustomField>
 */
class TaskCustomFieldFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TaskCustomField::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => null,
            'name' => ucfirst($this->faker->unique()->words(2, true)),
            'type' => TaskCustomField::TYPE_TEXT,
            'is_active' => true,
        ];
    }

    /**
     * @param  array<int, string>  $options
     */
    public function select(array $options = ['Web', 'Mobile', 'API']): static
    {
        return $this->state(fn () => ['type' => TaskCustomField::TYPE_SELECT, 'options' => $options]);
    }

    public function ofType(string $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }
}
