<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Services\Insight\RiskDetectionService;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Rules-based insight walk-through on the task demos: an idle in-progress
 * task, a week where the member is over capacity with work that has not
 * started (so balancing suggestions appear), and one risk the manager has
 * already acknowledged; the demo manager can open Team Workload. Each part
 * is added once. Needs TaskDemoSeeder first.
 */
class InsightDemoSeeder extends Seeder
{
    private const EXTRA_WORK = [
        ['Prepare the Q4 load-test report', 960],
        ['Move notification templates to the new mailer', 900],
    ];

    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->whereNotNull('employee_id')->first();
        $member = User::where('email', 'demo.member@tmps.test')->whereNotNull('employee_id')->first();
        if (! $manager || ! $member) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }
        $companyId = Employee::withoutGlobalScopes()->whereKey($member->employee_id)->value('company_id');

        // Balancing suggestions live on Team Workload, which managers need to see.
        $manager->role->permissions()->syncWithoutDetaching(Permission::where('slug', 'workload.access')->pluck('id'));
        cache()->forget("role:{$manager->role_id}:permissions");

        $this->makeIdleTask($member, $companyId);
        $this->addExtraWork($member, $manager, $companyId);
        $acknowledged = $this->acknowledgeOne($manager);

        $this->command?->info('Insight demo data ready:');
        $this->command?->line('  Risks (menu): overdue, blocked, idle, slipping and over-capacity risks'.($acknowledged ? '; one already acknowledged by the manager' : ''));
        $this->command?->line('  Team Workload: the member is over capacity this week, with suggestions to balance it');
        $this->command?->line('  A task\'s details → "Suggest dates"; Tasks search → try "my overdue tasks" or "আজকের জরুরি কাজ"; a project\'s Overview → Summary');
    }

    /**
     * One in-progress task nobody has touched for ten days.
     */
    private function makeIdleTask(User $member, int $companyId): void
    {
        $inProgress = TaskStatus::where('category', TaskStatus::CATEGORY_IN_PROGRESS)->value('id');
        $task = Task::withoutGlobalScopes()->where('company_id', $companyId)->where('assignee_id', $member->employee_id)
            ->where('task_status_id', $inProgress)->whereNull('archived_at')->orderBy('id')->first();
        if ($task && $task->updated_at->gt(now()->subDays(8))) {
            DB::table('tasks')->where('id', $task->id)->update(['updated_at' => now()->subDays(10)]);
        }
    }

    /**
     * Two not-started tasks this week that push the member past capacity.
     */
    private function addExtraWork(User $member, User $manager, int $companyId): void
    {
        $todo = TaskStatus::where('category', TaskStatus::CATEGORY_TODO)->where('is_default', true)->value('id')
            ?? TaskStatus::where('category', TaskStatus::CATEGORY_TODO)->value('id');
        $weekStart = CarbonImmutable::today()->startOfWeek(((int) config('workload.week_starts_on')) % 7);
        $project = Project::where('name', 'Customer self-service portal')->first();
        $projectId = $project?->acceptsTasks() ? $project->id : null;

        $employee = Employee::withoutGlobalScopes()->find($member->employee_id, ['id', 'branch_id', 'department_id', 'team_id']);

        auth('api')->setUser($manager);
        foreach (self::EXTRA_WORK as $index => [$title, $minutes]) {
            if (Task::withoutGlobalScopes()->where('title', $title)->exists()) {
                continue;
            }
            // Through the task service, so the code, organization units and history are set as usual.
            app(TaskService::class)->storeTask([
                'company_id' => $companyId,
                'branch_id' => $employee->branch_id,
                'department_id' => $employee->department_id,
                'team_id' => $employee->team_id,
                'project_id' => $projectId,
                'title' => $title,
                'task_status_id' => $todo,
                'priority' => Task::PRIORITY_MEDIUM,
                'assignee_id' => $member->employee_id,
                'estimate_minutes' => $minutes,
                'start_date' => $weekStart->toDateString(),
                'due_date' => $weekStart->addDays(4 + $index)->toDateString(),
            ]);
        }
        auth('api')->forgetUser();
    }

    /**
     * The manager has already seen one risk and said what is being done.
     */
    private function acknowledgeOne(User $manager): bool
    {
        auth('api')->setUser($manager);
        $service = app(RiskDetectionService::class);
        $risk = $service->detect($manager, CarbonImmutable::today())
            ->first(fn (array $risk) => $risk['rule'] === 'milestone_slipping' && $risk['can_manage']);
        $done = false;
        if ($risk && ! DB::table('risk_acknowledgements')->where('risk_key', $risk['key'])->exists()) {
            $service->respond(['key' => $risk['key'], 'action' => 'acknowledged', 'note' => 'Discussed in the standup; pipeline fix is in review.']);
            $done = true;
        }
        auth('api')->forgetUser();

        return $done;
    }
}
