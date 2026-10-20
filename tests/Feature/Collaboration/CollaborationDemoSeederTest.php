<?php

use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskComment;
use App\Models\Task\TaskCustomField;
use App\Models\Task\TaskCustomFieldValue;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\CollaborationDemoSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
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

test('demo data attaches real files to the launch task', function () {
    $this->seed(DemoDataSeeder::class);

    $task = Task::where('title', 'Launch customer self-service portal')->whereNull('parent_id')->first();
    $names = $task->attachments()->orderBy('id')->pluck('original_name')->all();

    expect($names)->toBe(['Beta runbook.pdf', 'Beta customers.csv', 'Login screen.png'])
        ->and($task->attachments()->pluck('mime_type')->all())->toContain('application/pdf', 'image/png');
    $task->attachments->each(fn ($attachment) => Storage::disk('local')->assertExists($attachment->path));
});

test('demo data defines custom fields with values on the portal tasks', function () {
    $this->seed(DemoDataSeeder::class);

    $task = Task::where('title', 'Launch customer self-service portal')->whereNull('parent_id')->first();

    expect(TaskCustomField::withoutGlobalScopes()->pluck('name')->all())->toContain('Platform', 'Customer ticket', 'Billable')
        ->and(TaskCustomFieldValue::where('task_id', $task->id)->count())->toBe(5)
        ->and(TaskCustomField::withoutGlobalScopes()->where('name', 'Legacy cost centre')->value('is_active'))->toBeFalse();
});

test('demo data leaves bell notifications for the demo member', function () {
    $this->seed(DemoDataSeeder::class);

    $member = User::where('email', 'demo.member@tmps.test')->first();
    $kinds = $member->notifications()->get()->pluck('data.kind')->unique()->values()->all();

    expect($kinds)->toContain('mentioned', 'assigned', 'due_soon');

    $count = $member->notifications()->count();
    $this->seed(CollaborationDemoSeeder::class);
    expect($member->notifications()->count())->toBe($count);
});
