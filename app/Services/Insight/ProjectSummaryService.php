<?php

namespace App\Services\Insight;

use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Project\ProjectActivity;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Services\Project\ProjectService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A plain-language summary of a project, written by fixed templates from its
 * counts, milestones, blockers, health, risks and recent activity. It is
 * marked as generated so it is never mistaken for something a person wrote.
 */
final class ProjectSummaryService
{
    private const RECENT_DAYS = 7;

    public function __construct(
        private readonly ProjectService $projects,
        private readonly RiskDetectionService $risks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(Project $project): array
    {
        $project = $this->projects->showProject($project);
        $today = CarbonImmutable::today();
        $since = $today->subDays(self::RECENT_DAYS);
        $stats = $project->taskStats ?? [];

        $sections = array_values(array_filter([
            $this->section('Progress', 'tabler-chart-donut', $this->progress($project, $stats, $since)),
            $this->section('Milestones', 'tabler-flag', $this->milestones($project, $today)),
            $this->section('Blockers', 'tabler-lock', $this->blockers($project)),
            $this->section('Risks', 'tabler-alert-triangle', $this->riskLines($project)),
            $this->section('Last '.self::RECENT_DAYS.' days', 'tabler-history', $this->recent($project, $since)),
            $this->section('Who is on it', 'tabler-users', $this->people($project)),
        ]));

        $headline = $this->headline($project, $stats);

        return [
            'headline' => $headline,
            'health' => $project->health ? ['level' => $project->health['level'], 'label' => $project->health['label'] ?? null] : null,
            'sections' => $sections,
            'text' => $headline."\n\n".collect($sections)->map(fn (array $section) => $section['title'].":\n".collect($section['lines'])->map(fn (string $line) => "- {$line}")->implode("\n"))->implode("\n\n"),
            'generated_at' => now()->toIso8601String(),
            'rules_version' => config('insights.rules_version'),
        ];
    }

    private function headline(Project $project, array $stats): string
    {
        $total = (int) ($stats['total'] ?? 0);
        $done = (int) ($stats['done'] ?? 0);
        $health = $project->health['label'] ?? null;
        // Same basis as the project page: cancelled tasks are left out of the percentage.
        $parts = [($health ? "{$health}: " : '').($total ? "{$done} of ".($total - (int) ($stats['cancelled'] ?? 0)).' tasks done ('.($stats['percent'] ?? 0).'%)' : 'no tasks yet')];
        if ($overdue = (int) ($stats['overdue'] ?? 0)) {
            $parts[] = "{$overdue} overdue";
        }
        if ($blocked = (int) ($stats['blocked'] ?? 0)) {
            $parts[] = "{$blocked} blocked";
        }
        if ($project->planned_end_date) {
            $end = CarbonImmutable::parse($project->planned_end_date);
            $parts[] = $end->isPast() ? 'planned to end '.$end->format('j M').' (passed)' : 'ends '.$end->format('j M');
        }

        return ucfirst(implode(', ', $parts)).'.';
    }

    /**
     * @return array<int, string>
     */
    private function progress(Project $project, array $stats, CarbonImmutable $since): array
    {
        $tasks = Task::withoutGlobalScopes()->where('project_id', $project->id)->whereNull('archived_at');
        $finished = (clone $tasks)->whereHas('status', fn ($q) => $q->where('category', TaskStatus::CATEGORY_DONE))->where('completed_at', '>=', $since)->count();
        $added = (clone $tasks)->where('created_at', '>=', $since)->count();
        $open = (int) ($stats['open'] ?? 0);
        $unestimated = (clone $tasks)->open()->whereNull('estimate_minutes')->count();

        return array_values(array_filter([
            "{$open} task".($open === 1 ? '' : 's').' open; '.$finished.' finished and '.$added.' added in the last '.self::RECENT_DAYS.' days.',
            $finished > $added ? 'More work is being finished than added.' : ($added > $finished ? 'More work is being added than finished.' : null),
            $unestimated ? "{$unestimated} open task".($unestimated === 1 ? ' has' : 's have').' no estimate.' : null,
        ]));
    }

    /**
     * @return array<int, string>
     */
    private function milestones(Project $project, CarbonImmutable $today): array
    {
        $open = ProjectMilestone::where('project_id', $project->id)->whereNull('completed_at')->whereNotNull('due_date')->orderBy('due_date')
            ->withCount(['tasks' => fn ($q) => $q->withoutGlobalScopes()->whereNull('archived_at'), 'tasks as open_tasks_count' => fn ($q) => $q->withoutGlobalScopes()->open()])
            ->get();
        $lines = [];
        foreach ($open->filter(fn (ProjectMilestone $milestone) => $milestone->due_date->lt($today)) as $late) {
            $lines[] = "{$late->name} is ".(int) $late->due_date->diffInDays($today).' days past its target ('.$late->due_date->format('j M').") with {$late->open_tasks_count} of {$late->tasks_count} tasks open".($late->reschedule_count ? "; it moved {$late->reschedule_count} time".($late->reschedule_count === 1 ? '' : 's') : '').'.';
        }
        if ($next = $open->first(fn (ProjectMilestone $milestone) => $milestone->due_date->gte($today))) {
            $lines[] = "Next: {$next->name} on ".$next->due_date->format('j M')." — {$next->open_tasks_count} of {$next->tasks_count} tasks still open.";
        }
        $done = ProjectMilestone::where('project_id', $project->id)->whereNotNull('completed_at')->count();
        if ($done) {
            $lines[] = "{$done} milestone".($done === 1 ? '' : 's').' completed so far.';
        }

        return $lines;
    }

    /**
     * Open tasks waiting on unfinished ones; only tasks the user can open are named.
     *
     * @return array<int, string>
     */
    private function blockers(Project $project): array
    {
        $blocked = Task::accessible()->open()->where('tasks.project_id', $project->id)
            ->whereHas('blockedBy', fn ($q) => $q->withoutGlobalScopes()->open())
            ->with(['blockedBy' => fn ($q) => $q->withoutGlobalScopes()->open()->select('tasks.id', 'tasks.code', 'tasks.assignee_id')->with('assignee:id,name')])
            ->limit(5)->get(['tasks.id', 'tasks.code', 'tasks.title']);
        $visible = Task::accessible()->whereIn('tasks.id', $blocked->pluck('blockedBy')->flatten()->pluck('id'))->pluck('tasks.id')->all();

        return $blocked->map(fn (Task $task) => "{$task->code} waits on ".$task->blockedBy->map(fn ($blocker) => in_array($blocker->id, $visible, true)
            ? $blocker->code.($blocker->assignee ? " ({$blocker->assignee->name})" : '')
            : 'a task you cannot open')->implode(', ').'.')->all();
    }

    /**
     * @return array<int, string>
     */
    private function riskLines(Project $project): array
    {
        $health = collect($project->health['reasons'] ?? [])->reject(fn (array $reason) => $reason['code'] === 'on_track')->pluck('message');
        $risks = $this->risks->forProject($project)->map(fn (array $risk) => ($risk['subject']['code'] ? "{$risk['subject']['code']}: " : "{$risk['subject']['label']}: ").$risk['reason']);

        return $health->merge($risks)->take(6)->values()->all();
    }

    /**
     * @return array<int, string>
     */
    private function recent(Project $project, CarbonImmutable $since): array
    {
        $events = ProjectActivity::where('project_id', $project->id)->where('created_at', '>=', $since)->get(['event']);
        $lines = $events->groupBy('event')->map(fn (Collection $group, string $event) => $this->eventLine($event, $group->count()))->filter()->values()->all();

        return $lines ?: ['No changes to the project itself.'];
    }

    private function eventLine(string $event, int $count): ?string
    {
        $times = $count === 1 ? 'once' : "{$count} times";

        return match (true) {
            str_starts_with($event, 'milestone_completed') => "{$count} milestone".($count === 1 ? '' : 's').' completed.',
            str_starts_with($event, 'milestone_') => "Milestones changed {$times}.",
            str_starts_with($event, 'deliverable_') => "Deliverables changed {$times}.",
            str_starts_with($event, 'member') => "Membership changed {$times}.",
            str_starts_with($event, 'cost') || str_starts_with($event, 'budget') => "Budget or costs changed {$times}.",
            str_contains($event, 'status') => "Status changed {$times}.",
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function people(Project $project): array
    {
        $rows = collect($this->projects->memberTaskStats($project))->filter(fn (array $row) => $row['open'] > 0)->sortByDesc('open')->take(5);
        $names = Employee::withoutGlobalScopes()->whereIn('id', $rows->pluck('employee_id'))->pluck('name', 'id');

        return $rows->map(fn (array $row) => ($names[$row['employee_id']] ?? 'Someone').": {$row['open']} open".($row['overdue'] ? " ({$row['overdue']} overdue)" : '').'.')
            ->values()->all();
    }

    /**
     * @param  array<int, string>  $lines
     * @return array{title: string, icon: string, lines: array<int, string>}|null
     */
    private function section(string $title, string $icon, array $lines): ?array
    {
        return $lines ? ['title' => $title, 'icon' => $icon, 'lines' => array_values($lines)] : null;
    }
}
