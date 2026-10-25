<?php

namespace Database\Factories\Task;

use App\Models\Task\Task;
use App\Models\Task\TaskAttachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaskAttachment>
 */
class TaskAttachmentFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = TaskAttachment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'uploaded_by' => User::factory(),
            'original_name' => $this->faker->word().'.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'size' => $this->faker->numberBetween(1000, 500000),
            'disk' => 'local',
            'path' => 'task-attachments/'.Str::uuid().'.pdf',
            'checksum' => hash('sha256', Str::random()),
        ];
    }
}
