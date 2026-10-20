<?php

use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use Database\Seeders\AccessSeeder;
use Database\Seeders\CollaborationDemoSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    createUser(['role_id' => 1]);
});

test('demo data adds milestones with linked tasks once', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(CollaborationDemoSeeder::class);

    $portal = Project::where('name', 'Customer self-service portal')->first();
    $milestones = $portal->milestones()->orderBy('due_date')->get();

    expect($milestones->pluck('name')->all())->toBe(['Design sign-off', 'Beta release', 'Public launch'])
        ->and($milestones[0]->isCompleted())->toBeTrue()
        ->and(Task::where('milestone_id', $milestones[1]->id)->count())->toBeGreaterThan(1)
        ->and(ProjectMilestone::count())->toBe(4)
        ->and(Project::where('name', 'CI reliability')->first()->milestones()->first()->isOverdue())->toBeTrue();
});

test('demo data adds a comment thread with mentions and replies', function () {
    $this->seed(DemoDataSeeder::class);

    $task = Task::where('title', 'Launch customer self-service portal')->whereNull('parent_id')->first();
    $question = TaskComment::where('task_id', $task->id)->whereNull('parent_id')->oldest('id')->first();

    expect($question->mentions()->count())->toBe(2)
        ->and($question->replies()->count())->toBe(2)
        ->and($question->replies()->first()->edited_at)->not->toBeNull()
        ->and(TaskComment::where('task_id', $task->id)->whereNotNull('deleted_at')->count())->toBe(1);

    $this->seed(CollaborationDemoSeeder::class);
    expect(TaskComment::where('task_id', $task->id)->count())->toBe(5);
});
