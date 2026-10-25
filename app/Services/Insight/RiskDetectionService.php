<?php

namespace App\Services\Insight;

use App\Exceptions\ApiException;
use App\Models\Insight\RiskAcknowledgement;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Models\User;
use App\Services\Workload\WorkloadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Risks found by fixed rules (config/insights.php), each with the rule and
 * the facts that triggered it. Only work the user can see is checked. People
 * who manage the subject can acknowledge or dismiss a risk; every response is
 * kept. A risk's key includes the situation it saw (a due date, the blockers,
 * the week), so when that changes the risk is shown again.
 */
final class RiskDetectionService
{
    public const RULES = [
        'overdue_priority' => 'Overdue high-priority task',
        'blocked_long' => 'Blocked for a long time',
        'inactive' => 'In progress but idle',
        'milestone_slipping' => 'Milestone slipping',
        'over_capacity' => 'Over capacity',
    ];

    public function __construct(private readonly WorkloadService $workload) {}

    /**
     * @return array<string, mixed>
     */
    public function list(array $filters): array
    {
        $user = auth('api')->user();
        $today = CarbonImmutable::today();
        $risks = $this->detect($user, $today);
        $this->attachState($risks, $today);

        $state = $filters['state'] ?? 'active';
        $visible = $risks
            ->when(! empty($filters['rule']), fn (Collection $items) => $items->where('rule', $filters['rule']))
            ->when(! empty($filters['project_id']), fn (Collection $items) => $items->filter(fn (array $risk) => ($risk['project']['id'] ?? null) === (int) $filters['project_id']))
            ->filter(fn (array $risk) => match ($state) {
                'all' => true,
                'dismissed' => $risk['state'] === RiskAcknowledgement::DISMISSED,
                'acknowledged' => $risk['state'] === RiskAcknowledgement::ACKNOWLEDGED,
                default => $risk['state'] !== RiskAcknowledgement::DISMISSED,
            })
            ->sortBy([['severity_rank', 'asc'], ['sort', 'desc']])
            ->values();

        $active = $risks->where('state', '!=', RiskAcknowledgement::DISMISSED);

        return [
            'risks' => $visible->map(fn (array $risk) => collect($risk)->except(['severity_rank', 'sort', 'subject_model'])->all())->all(),
            'summary' => [
                'active' => $active->count(),
                'high' => $active->where('severity', 'high')->count(),
                'new' => $active->where('state', 'open')->count(),
                'acknowledged' => $risks->where('state', RiskAcknowledgement::ACKNOWLEDGED)->count(),
                'dismissed' => $risks->where('state', RiskAcknowledgement::DISMISSED)->count(),
                'by_rule' => collect(self::RULES)->map(fn (string $label, string $rule) => [
                    'rule' => $rule,
                    'label' => $label,
                    'count' => $active->where('rule', $rule)->count(),
                ])->values()->all(),
            ],
            'rules' => $this->ruleDefinitions(),
            'rules_version' => config('insights.rules_version'),
        ];
    }

    /**
     * Acknowledge, dismiss (optionally until a date) or reopen a risk the user can see and manage.
     *
     * @param  array{key: string, action: string, note?: ?string, until?: ?string}  $data
     * @return array<string, mixed>
     */
    public function respond(array $data): array
    {
        $user = auth('api')->user();
        $risk = $this->detect($user, CarbonImmutable::today())->firstWhere('key', $data['key']);
        if (! $risk) {
            throw new ApiException('This risk is no longer detected, or you cannot see it.', 404);
        }
        if (! $risk['can_manage']) {
            throw new ApiException('Only people who manage this '.$risk['subject']['type'].' can respond to its risks.', 403);
        }

        RiskAcknowledgement::create([
            'risk_key' => $risk['key'],
            'rule' => $risk['rule'],
            'subject_type' => $risk['subject']['type'],
            'subject_id' => $risk['subject']['id'],
            'action' => $data['action'],
            'note' => ($data['note'] ?? null) ?: null,
            'until' => $data['action'] === RiskAcknowledgement::DISMISSED ? ($data['until'] ?? null) : null,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        return $this->history($risk['key']);
    }

    /**
     * Responses to a risk and to earlier situations of the same rule and subject.
     *
     * @return array<string, mixed>
     */
    public function history(string $key): array
    {
        [$rule, $type, $id] = array_pad(explode(':', $key), 3, null);

        return [
            'key' => $key,
            'history' => RiskAcknowledgement::query()->where('rule', $rule)->where('subject_type', $type)->where('subject_id', (int) $id)
                ->with('user:id,name')->orderByDesc('id')->limit(50)->get()
                ->map(fn (RiskAcknowledgement $row) => [
                    'action' => $row->action,
                    'note' => $row->note,
                    'until' => $row->until?->toDateString(),
                    'by' => $row->user?->name,
                    'at' => $row->created_at,
                    'current' => $row->risk_key === $key,
                ])->all(),
        ];
    }

    /**
     * All risks for the user, with whether they may respond to each.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function detect(User $user, CarbonImmutable $today): Collection
    {
        return collect([
            ...$this->overdueTasks($user, $today),
            ...$this->blockedTasks($user, $today),
            ...$this->inactiveTasks($user, $today),
            ...$this->slippingMilestones($user, $today),
            ...$this->overCapacity($user, $today),
        ]);
    }

    /**
     * Risks for one project, for its summary.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forProject(Project $project): Collection
    {
        $today = CarbonImmutable::today();
        $risks = $this->detect(auth('api')->user(), $today)->filter(fn (array $risk) => ($risk['project']['id'] ?? null) === $project->id);
        $this->attachState($risks, $today);

        return $risks->where('state', '!=', RiskAcknowledgement::DISMISSED)->values();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function overdueTasks(User $user, CarbonImmutable $today): array
    {
        $rule = config('insights.risks');

        return $this->taskQuery()
            ->where('tasks.priority', '>=', $rule['overdue_priority'])
            ->whereNotNull('tasks.due_date')
            ->whereDate('tasks.due_date', '<', $today->toDateString())
            ->get()
            ->map(function (Task $task) use ($user, $today) {
                $days = (int) CarbonImmutable::parse($task->due_date)->diffInDays($today);

                return $this->risk('overdue_priority', $task, $user, $task->due_date->toDateString(),
                    $task->priority === Task::PRIORITY_URGENT || $days >= 7 ? 'high' : 'medium',
                    Task::PRIORITIES[$task->priority]." priority and {$days} day".($days === 1 ? '' : 's').' overdue (due '.$this->day($task->due_date).').',
                    ['days_overdue' => $days, 'priority' => $task->priority], $days);
            })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function blockedTasks(User $user, CarbonImmutable $today): array
    {
        $cutoff = now()->subDays((int) config('insights.risks.blocked_days'));
        $openBlockers = fn ($q) => $q->withoutGlobalScopes()->open()->where('task_dependencies.created_at', '<=', $cutoff);

        $tasks = $this->taskQuery()->whereHas('blockedBy', $openBlockers)
            ->with(['blockedBy' => fn ($q) => $openBlockers($q)->select('tasks.id', 'tasks.code', 'tasks.due_date', 'tasks.task_status_id')->with('status:id,name')])
            ->get();
        $visible = Task::accessible($user)->whereIn('tasks.id', $tasks->pluck('blockedBy')->flatten()->pluck('id')->unique())->pluck('tasks.id')->all();

        return $tasks->map(function (Task $task) use ($user, $today, $visible) {
            $since = CarbonImmutable::parse($task->blockedBy->min(fn ($blocker) => $blocker->pivot->created_at))->startOfDay();
            $days = (int) $since->diffInDays($today);
            $names = $task->blockedBy->map(fn ($blocker) => in_array($blocker->id, $visible, true)
                ? "{$blocker->code} ({$blocker->status?->name}".($blocker->due_date ? ', due '.$this->day($blocker->due_date) : '').')'
                : 'a task you cannot open')->implode(', ');
            $overdue = $task->due_date && $task->due_date->lt($today);

            return $this->risk('blocked_long', $task, $user, $task->blockedBy->pluck('id')->sort()->implode('-'),
                $overdue ? 'high' : 'medium',
                "Waiting {$days} days on {$names}.".($overdue ? ' The task itself is overdue.' : ''),
                ['days_blocked' => $days, 'blockers' => $task->blockedBy->count()], $days);
        })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function inactiveTasks(User $user, CarbonImmutable $today): array
    {
        $days = (int) config('insights.risks.inactive_days');

        return $this->taskQuery()
            ->whereHas('status', fn (Builder $q) => $q->where('category', TaskStatus::CATEGORY_IN_PROGRESS))
            ->where('tasks.updated_at', '<=', now()->subDays($days))
            ->get()
            ->map(function (Task $task) use ($user, $today) {
                $idle = (int) CarbonImmutable::parse($task->updated_at)->startOfDay()->diffInDays($today);

                return $this->risk('inactive', $task, $user, $task->updated_at->toDateString(), 'medium',
                    "In progress but unchanged for {$idle} days (last change ".$this->day($task->updated_at).').',
                    ['days_idle' => $idle], $idle);
            })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function slippingMilestones(User $user, CarbonImmutable $today): array
    {
        $rule = config('insights.risks');
        $soon = $today->addDays($rule['milestone_soon_days']);

        return ProjectMilestone::query()
            ->whereIn('project_milestones.project_id', Project::query()->accessible($user)->select('projects.id'))
            ->whereNull('project_milestones.completed_at')
            ->whereNotNull('project_milestones.due_date')
            ->whereDate('project_milestones.due_date', '<=', $soon->toDateString())
            ->with('project')
            ->withCount([
                'tasks' => fn (Builder $q) => $q->withoutGlobalScopes()->whereNull('archived_at'),
                'tasks as open_tasks_count' => fn (Builder $q) => $q->withoutGlobalScopes()->open(),
            ])
            ->limit($rule['per_rule_limit'])
            ->get()
            ->map(function (ProjectMilestone $milestone) use ($user, $today, $rule) {
                $due = CarbonImmutable::parse($milestone->due_date);
                $openShare = $milestone->tasks_count ? (int) round($milestone->open_tasks_count * 100 / $milestone->tasks_count) : 0;
                $late = $due->lt($today);
                if (! $late && $openShare <= $rule['milestone_open_percent']) {
                    return null;
                }
                $moved = $milestone->reschedule_count ? ' Its target moved '.$milestone->reschedule_count.' time'.($milestone->reschedule_count === 1 ? '' : 's').'.' : '';
                $tasks = "{$milestone->open_tasks_count} of {$milestone->tasks_count} tasks open";

                return [
                    ...$this->base('milestone_slipping', 'milestone', $milestone->id, $due->toDateString()),
                    'severity' => $late ? 'high' : 'medium',
                    'severity_rank' => $late ? 0 : 1,
                    'sort' => $late ? (int) $due->diffInDays($today) : 0,
                    'subject' => ['type' => 'milestone', 'id' => $milestone->id, 'label' => $milestone->name, 'code' => null],
                    'project' => $milestone->project?->only(['id', 'code', 'name']),
                    'assignee' => null,
                    'reason' => $late
                        ? ((int) $due->diffInDays($today)).' days past its target ('.$this->day($due).") with {$tasks}.{$moved}"
                        : 'Due '.$this->day($due)." with {$tasks} ({$openShare}%).{$moved}",
                    'facts' => ['open_tasks' => $milestone->open_tasks_count, 'tasks' => $milestone->tasks_count, 'moved' => $milestone->reschedule_count],
                    'can_manage' => (bool) $milestone->project?->isManageableBy($user),
                ];
            })->filter()->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function overCapacity(User $user, CarbonImmutable $today): array
    {
        $limit = (int) config('insights.risks.over_capacity_percent');
        $from = $today->startOfWeek(((int) config('workload.week_starts_on')) % 7);
        $employees = $this->workload->visibleEmployees($user)->where('employees.is_active', true)
            ->limit((int) config('workload.max_employees'))->get(['id', 'name', 'code', 'image', 'department_id', 'team_id']);

        return $this->workload->summarize($employees, $from, $from->addDays(6))
            ->filter(fn (array $row) => $row['load_percent'] !== null && $row['load_percent'] > $limit)
            ->map(fn (array $row) => [
                ...$this->base('over_capacity', 'employee', $row['employee']['id'], $from->toDateString()),
                'severity' => $row['load_percent'] >= 130 ? 'high' : 'medium',
                'severity_rank' => $row['load_percent'] >= 130 ? 0 : 1,
                'sort' => $row['load_percent'],
                'subject' => ['type' => 'employee', 'id' => $row['employee']['id'], 'label' => $row['employee']['name'], 'code' => $row['employee']['code']],
                'project' => null,
                'assignee' => null,
                'reason' => 'Planned '.$this->hours($row['assigned_minutes']).' against '.$this->hours($row['capacity_minutes'])." of capacity this week ({$row['load_percent']}%).",
                'facts' => ['load_percent' => $row['load_percent'], 'week_start' => $from->toDateString()],
                'can_manage' => $user->employee_id === $row['employee']['id'] || $user->check('workload.edit'),
            ])->values()->all();
    }

    private function taskQuery(): Builder
    {
        return Task::query()->accessible()->open()
            ->with(['project:id,code,name', 'assignee:id,name', 'orgUnits'])
            ->limit((int) config('insights.risks.per_rule_limit'));
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function risk(string $rule, Task $task, User $user, string $fingerprint, string $severity, string $reason, array $facts, int $sort): array
    {
        return [
            ...$this->base($rule, 'task', $task->id, $fingerprint),
            'severity' => $severity,
            'severity_rank' => $severity === 'high' ? 0 : 1,
            'sort' => $sort,
            'subject' => ['type' => 'task', 'id' => $task->id, 'label' => $task->title, 'code' => $task->code],
            'project' => $task->project?->only(['id', 'code', 'name']),
            'assignee' => $task->assignee?->name,
            'reason' => $reason,
            'facts' => $facts,
            'can_manage' => $task->isManageableBy($user),
        ];
    }

    /**
     * @return array{key: string, rule: string, rule_label: string}
     */
    private function base(string $rule, string $type, int $id, string $fingerprint): array
    {
        return ['key' => substr("{$rule}:{$type}:{$id}:{$fingerprint}", 0, 191), 'rule' => $rule, 'rule_label' => self::RULES[$rule]];
    }

    /**
     * The latest response to each risk; an expired dismissal counts as open.
     *
     * @param  Collection<int, array<string, mixed>>  $risks
     */
    private function attachState(Collection &$risks, CarbonImmutable $today): void
    {
        $latest = RiskAcknowledgement::query()->whereIn('risk_key', $risks->pluck('key'))
            ->whereIn('id', RiskAcknowledgement::query()->selectRaw('MAX(id)')->whereIn('risk_key', $risks->pluck('key'))->groupBy('risk_key'))
            ->with('user:id,name')->get()->keyBy('risk_key');

        $risks = $risks->map(function (array $risk) use ($latest, $today) {
            $row = $latest[$risk['key']] ?? null;
            $expired = $row && $row->action === RiskAcknowledgement::DISMISSED && $row->until && $row->until->lt($today);
            $state = ! $row || $expired || $row->action === RiskAcknowledgement::REOPENED ? 'open' : $row->action;

            return [
                ...$risk,
                'state' => $state,
                'response' => $row && $state !== 'open' ? [
                    'by' => $row->user?->name,
                    'at' => $row->created_at,
                    'note' => $row->note,
                    'until' => $row->until?->toDateString(),
                ] : null,
            ];
        });
    }

    /**
     * @return array<int, array{rule: string, label: string, description: string}>
     */
    private function ruleDefinitions(): array
    {
        $rule = config('insights.risks');

        return [
            ['rule' => 'overdue_priority', 'label' => self::RULES['overdue_priority'], 'description' => 'Open tasks of '.Task::PRIORITIES[$rule['overdue_priority']].' priority or higher past their due date. High when urgent or a week late.'],
            ['rule' => 'blocked_long', 'label' => self::RULES['blocked_long'], 'description' => "Open tasks waiting on an unfinished task for {$rule['blocked_days']} days or more. High when the task is also overdue."],
            ['rule' => 'inactive', 'label' => self::RULES['inactive'], 'description' => "Tasks in progress that nobody changed for {$rule['inactive_days']} days."],
            ['rule' => 'milestone_slipping', 'label' => self::RULES['milestone_slipping'], 'description' => "Open milestones past their target (high), or due within {$rule['milestone_soon_days']} days with more than {$rule['milestone_open_percent']}% of their tasks open."],
            ['rule' => 'over_capacity', 'label' => self::RULES['over_capacity'], 'description' => "People planned above {$rule['over_capacity_percent']}% of their capacity this week (high from 130%), counted as in Team Workload."],
        ];
    }

    private function day($date): string
    {
        return CarbonImmutable::parse($date)->format('j M');
    }

    private function hours(int $minutes): string
    {
        $hours = round($minutes / 60, 1);

        return (fmod($hours, 1.0) === 0.0 ? (int) $hours : $hours).'h';
    }
}
