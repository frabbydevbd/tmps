<?php

namespace Database\Seeders;

use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Services\Task\TaskService;
use App\Services\TimeTracking\TimeEntryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fills every section of the developer's My Work page: work due today and
 * this week, a task to support, one to review, and two weeks of completed
 * work with logged time. Created through the services while "travelling"
 * back in time, so the history reads naturally. Needs TaskDemoSeeder,
 * ProjectDemoSeeder and TimeEntryDemoSeeder first. Re-running is a no-op.
 */
class MyWorkDemoSeeder extends Seeder
{
    public const MARKER_TITLE = 'Fix SSO redirect loop on Safari';

    private TaskService $tasks;

    private TimeEntryService $time;

    private CarbonImmutable $today;

    /** @var array<string, int> */
    private array $statusIds;

    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $member = User::where('email', 'demo.member@tmps.test')->first();
        if (! $manager?->employee_id || ! $member?->employee_id) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }

        if (Task::withoutGlobalScopes()->where('title', self::MARKER_TITLE)->exists()) {
            $this->command?->info('My Work demo data already exists.');

            return;
        }

        $this->tasks = app(TaskService::class);
        $this->time = app(TimeEntryService::class);
        $this->today = CarbonImmutable::today();
        $this->statusIds = TaskStatus::where('is_active', true)->orderBy('display_order')->get()
            ->unique('category')->pluck('id', 'category')->all();

        $portal = Project::where('name', 'Customer self-service portal')->first();
        $ci = Project::where('name', 'CI reliability')->first();

        DB::transaction(function () use ($manager, $member, $portal, $ci) {
            $this->addOpenWork($manager, $member, $portal);
            $this->addCompletedWork($manager, $member, $portal, $ci);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        auth('api')->forgetUser();

        $this->command?->info('My Work demo data ready. Log in as demo.member@tmps.test (password '.TaskDemoSeeder::DEMO_PASSWORD.') and open My Work.');
    }

    /**
     * Open tasks in every due-date group, plus one to support and one to review.
     */
    private function addOpenWork(User $manager, User $member, ?Project $portal): void
    {
        $karim = $member->employee_id;
        $rahim = $manager->employee_id;
        $project = $portal ? ['project_id' => $portal->id] : [];

        $this->actAs($manager, 3);
        $sso = $this->tasks->storeTask([
            ...$project,
            'title' => self::MARKER_TITLE,
            'description' => 'Safari users bounce between the portal and the identity provider after login.',
            'priority' => Task::PRIORITY_URGENT,
            'assignee_id' => $karim,
            'start_date' => $this->day(-2),
            'due_date' => $this->day(0),
            'estimate_minutes' => 4 * 60,
        ]);
        $pagination = $this->tasks->storeTask([
            ...$project,
            'title' => 'Add pagination to the ticket list API',
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $karim,
            'due_date' => $this->day(0),
            'estimate_minutes' => 3 * 60,
        ]);
        $this->tasks->storeTask([
            ...$project,
            'title' => 'Write release notes for the portal beta',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $karim,
            'start_date' => $this->day(1),
            'due_date' => $this->day(2),
            'estimate_minutes' => 2 * 60,
        ]);
        $this->tasks->storeTask([
            ...$project,
            'title' => 'Load-test the ticket tracking API',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $karim,
            'start_date' => $this->day(8),
            'due_date' => $this->day(12),
            'estimate_minutes' => 6 * 60,
        ]);

        // Karim supports the manager's task and reviews another one.
        $webinar = $this->tasks->storeTask([
            ...$project,
            'title' => 'Plan the portal launch webinar',
            'priority' => Task::PRIORITY_MEDIUM,
            'assignee_id' => $rahim,
            'member_ids' => [$karim],
            'start_date' => $this->day(-1),
            'due_date' => $this->day(4),
            'estimate_minutes' => 5 * 60,
        ]);
        $emails = $this->tasks->storeTask([
            ...$project,
            'title' => 'Customer notification email templates',
            'description' => 'Ticket created, ticket updated and invoice ready emails.',
            'priority' => Task::PRIORITY_HIGH,
            'assignee_id' => $rahim,
            'reviewer_id' => $karim,
            'due_date' => $this->day(1),
            'estimate_minutes' => 4 * 60,
        ]);

        $this->actAs($manager, 2);
        $this->transition($webinar, TaskStatus::CATEGORY_IN_PROGRESS);
        $this->transition($emails, TaskStatus::CATEGORY_IN_PROGRESS);
        $this->actAs($manager, 1);
        $this->transition($emails, TaskStatus::CATEGORY_REVIEW);

        $this->actAs($member, 1);
        $this->transition($sso, TaskStatus::CATEGORY_IN_PROGRESS);
        $this->logTime($sso, 1, 150, true, 'Reproduced the loop and traced it to a cookie SameSite setting.');
        $this->logTime($webinar, 1, 45, false, 'Drafted the demo script.');

        $this->actAs($member, 0);
        $this->logTime($sso, 0, 90, true, 'Fixed the cookie flags and tested on Safari 18.');
        $this->transition($pagination, TaskStatus::CATEGORY_IN_PROGRESS);
        $this->logTime($pagination, 0, 60, true, 'Cursor pagination for the ticket list.');
    }

    /**
     * Two weeks of finished work: mostly on time, one late, one without a due date.
     */
    private function addCompletedWork(User $manager, User $member, ?Project $portal, ?Project $ci): void
    {
        $karim = $member->employee_id;
        $completed = [
            // [title, project, due day, created, done, [day => [minutes, billable]]]
            ['Set up error tracking for the portal', $portal, -6, -13, -7, [-10 => [120, true], -9 => [180, true], -7 => [60, true]]],
            ['Fix timezone bug in ticket timestamps', $portal, -5, -9, -3, [-6 => [90, true], -4 => [120, true], -3 => [45, true]]],
            ['Cache dependencies in the CI pipeline', $ci, -3, -11, -4, [-8 => [150, false], -5 => [90, false]]],
            ['Add a health-check endpoint', $portal, -1, -6, -2, [-2 => [75, true]]],
            ['Clean up unused feature flags', null, null, -5, 0, [-1 => [60, false]]],
        ];

        foreach ($completed as [$title, $project, $dueDay, $createdDay, $doneDay, $logs]) {
            $this->actAs($project?->manager_id === $karim ? $member : $manager, -$createdDay);
            $task = $this->tasks->storeTask([
                ...($project ? ['project_id' => $project->id] : []),
                'title' => $title,
                'priority' => Task::PRIORITY_MEDIUM,
                'assignee_id' => $karim,
                'start_date' => $this->day($createdDay + 1),
                'due_date' => $dueDay === null ? null : $this->day($dueDay),
                'estimate_minutes' => (int) (array_sum(array_column($logs, 0)) * 0.9 / 30) * 30 ?: 60,
            ]);

            $first = min(array_keys($logs));
            $this->actAs($member, -$first);
            $this->transition($task, TaskStatus::CATEGORY_IN_PROGRESS);

            foreach ($logs as $day => [$minutes, $billable]) {
                $this->actAs($member, -$day);
                $this->logTime($task, $day, $minutes, $billable, $billable ? 'Client work' : 'Internal work');
            }

            $this->actAs($member, -$doneDay);
            $this->transition($task, TaskStatus::CATEGORY_DONE);
        }
    }

    private function logTime(Task $task, int $day, int $minutes, bool $billable, string $description): void
    {
        $this->time->storeTimeEntry([
            'task_id' => $task->id,
            'work_date' => $this->day($day),
            'minutes' => $minutes,
            'is_billable' => $billable,
            'description' => $description,
        ]);
    }

    private function transition(Task $task, string $category): Task
    {
        return $this->tasks->transitionTask($task->refresh(), ['task_status_id' => $this->statusIds[$category]]);
    }

    /**
     * Act as the user at a moment some days ago, so timestamps and history read naturally.
     */
    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(9 + ($daysAgo % 8), 15 + ($daysAgo % 40));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
