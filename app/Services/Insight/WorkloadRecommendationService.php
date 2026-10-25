<?php

namespace App\Services\Insight;

use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use App\Services\Workload\WorkloadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Suggestions to balance a week: for each person planned beyond their
 * capacity, move a not-yet-started task to someone with free time (same team
 * first, then department, then company), or to the next week when nobody
 * has room. Nothing changes until a suggestion is applied, and each one says
 * why it was made.
 */
final class WorkloadRecommendationService
{
    public function __construct(private readonly WorkloadService $workload) {}

    /**
     * @return array<string, mixed>
     */
    public function recommend(array $data): array
    {
        $user = auth('api')->user();
        [$from, $to] = $this->workload->window($data);
        $employees = $this->workload->visibleEmployees($user)->where('employees.is_active', true)
            ->tap(function (Builder $q) use ($data) {
                foreach (['company_id', 'department_id', 'team_id'] as $column) {
                    if (! empty($data[$column])) {
                        $q->where("employees.{$column}", $data[$column]);
                    }
                }
            })
            ->limit((int) config('workload.max_employees'))
            ->get(['id', 'name', 'code', 'image', 'company_id', 'department_id', 'team_id']);
        $rows = $this->workload->summarize($employees, $from, $to);
        $people = $employees->keyBy('id');

        // Room each person has left; receivers are filled only up to a share of capacity.
        $receiverMax = (int) config('insights.recommendations.receiver_max_percent');
        $room = $rows->mapWithKeys(fn (array $row, int $id) => [$id => (int) floor($row['capacity_minutes'] * $receiverMax / 100) - $row['assigned_minutes']]);
        $load = $rows->mapWithKeys(fn (array $row, int $id) => [$id => $row['assigned_minutes']]);
        $capacity = $rows->mapWithKeys(fn (array $row, int $id) => [$id => $row['capacity_minutes']]);

        $suggestions = [];
        $limit = (int) config('insights.recommendations.limit');
        foreach ($rows->filter(fn (array $row) => $row['status'] === 'over')->sortByDesc('load_percent') as $id => $row) {
            foreach ($this->movableTasks($id, $from, $to) as $task) {
                if (count($suggestions) >= $limit || $load[$id] <= $capacity[$id]) {
                    break;
                }
                $minutes = $this->minutesInWindow($task, $from, $to);
                $receiver = $this->receiver($task, $people[$id], $people, $room, $minutes);
                $percentOf = fn (int $who, int $minutesFor) => $capacity[$who] ? (int) round($minutesFor * 100 / $capacity[$who]) : null;
                $fromBefore = $percentOf($id, $load[$id]);
                $base = [
                    'task' => [
                        'id' => $task->id, 'code' => $task->code, 'title' => $task->title, 'estimate_minutes' => $task->estimate_minutes,
                        'due_date' => $task->due_date?->toDateString(), 'lock_version' => $task->lock_version,
                        'can_manage' => $task->isManageableBy($user),
                    ],
                    'from' => ['id' => $id, 'name' => $people[$id]->name, 'load_percent' => $fromBefore, 'load_percent_after' => $percentOf($id, $load[$id] - $minutes)],
                    'minutes' => $minutes,
                ];
                $why = [
                    "{$people[$id]->name} is planned at {$fromBefore}% this week (".$this->hours($load[$id]).' of '.$this->hours($capacity[$id]).').',
                    "{$task->code} has not started and is not blocked, so moving it disturbs the least.",
                ];

                if ($receiver) {
                    [$receiverId, $relation] = $receiver;
                    $before = $percentOf($receiverId, $load[$receiverId]);
                    $after = $percentOf($receiverId, $load[$receiverId] + $minutes);
                    $suggestions[] = [
                        ...$base,
                        'type' => 'reassign',
                        'to' => ['id' => $receiverId, 'name' => $people[$receiverId]->name, 'load_percent' => $before, 'load_percent_after' => $after],
                        'reasons' => [...$why, "{$people[$receiverId]->name} is in the {$relation} and at {$before}% this week; with {$task->code} ({$this->hours($minutes)} this week) they would be at {$after}%."],
                    ];
                    $room[$receiverId] -= $minutes;
                    $load[$receiverId] += $minutes;
                } else {
                    $newDue = $to->addDays(7)->toDateString();
                    $suggestions[] = [
                        ...$base,
                        'type' => 'reschedule',
                        'to' => null,
                        'new_start_date' => $to->addDay()->toDateString(),
                        'new_due_date' => $task->due_date && $task->due_date->toDateString() > $newDue ? $task->due_date->toDateString() : $newDue,
                        'reasons' => [...$why, 'Nobody you can see in the same company has enough free time this week, so it moves to next week.'],
                    ];
                }
                $load[$id] -= $minutes;
            }
        }

        return [
            'window' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'overloaded' => $rows->where('status', 'over')->count(),
            'suggestions' => $suggestions,
            'definitions' => [
                'Overloaded = planned work in the week is more than capacity, counted as in Team Workload.',
                'Only open tasks that have not started, are not blocked, have an estimate and fall in the week are suggested; later due dates first.',
                "A receiver works in the same company and is filled to at most {$receiverMax}% of capacity; same team first, then same department.",
            ],
            'rules_version' => config('insights.rules_version'),
        ];
    }

    /**
     * Not-started, unblocked, estimated tasks of the person in the window, least urgent first.
     *
     * @return Collection<int, Task>
     */
    private function movableTasks(int $employeeId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Task::query()->accessible()->open()
            ->where('tasks.assignee_id', $employeeId)
            ->whereNotNull('tasks.estimate_minutes')
            ->whereHas('status', fn (Builder $q) => $q->where('category', TaskStatus::CATEGORY_TODO))
            ->whereDoesntHave('blockedBy', fn (Builder $q) => $q->withoutGlobalScopes()->open())
            ->whereRaw('DATE(COALESCE(tasks.start_date, tasks.due_date)) <= ?', [$to->toDateString()])
            ->whereRaw('DATE(COALESCE(tasks.due_date, tasks.start_date)) >= ?', [$from->toDateString()])
            ->with('orgUnits')
            ->orderByDesc('tasks.due_date')
            ->limit(20)
            ->get();
    }

    /**
     * The estimate's share that falls in the window, spread evenly over the task's days.
     */
    private function minutesInWindow(Task $task, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $start = CarbonImmutable::parse($task->start_date ?? $task->due_date);
        $end = CarbonImmutable::parse($task->due_date ?? $task->start_date);
        $days = max(1, $start->diffInDays($end) + 1);
        $overlap = max(0, $start->max($from)->diffInDays($end->min($to), false) + 1);

        return (int) round($task->estimate_minutes * min($days, $overlap) / $days);
    }

    /**
     * Someone in the same company with room for the minutes: same team, then department, then company.
     *
     * @return array{0: int, 1: string}|null
     */
    private function receiver(Task $task, $owner, Collection $people, Collection $room, int $minutes): ?array
    {
        $candidates = $people->filter(fn ($person) => $person->id !== $owner->id
            && $person->company_id === $owner->company_id
            && ($room[$person->id] ?? 0) >= $minutes);

        foreach ([['team_id', 'same team'], ['department_id', 'same department'], ['company_id', 'same company']] as [$column, $relation]) {
            $match = $candidates->filter(fn ($person) => $owner->{$column} && $person->{$column} === $owner->{$column})
                ->sortByDesc(fn ($person) => $room[$person->id])->first();
            if ($match) {
                return [$match->id, $relation];
            }
        }

        return null;
    }

    private function hours(int $minutes): string
    {
        $hours = round($minutes / 60, 1);

        return (fmod($hours, 1.0) === 0.0 ? (int) $hours : $hours).'h';
    }
}
