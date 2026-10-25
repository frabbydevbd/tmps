<?php

namespace App\Services\Report;

use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingMinutes;
use App\Models\Task\TaskStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Two separate views of meetings: whether the meeting itself was useful
 * (attendance, agenda, decisions, minutes, feedback) and whether what it
 * agreed was carried out (action items and decisions). They are never
 * combined into one score.
 */
final class MeetingEffectivenessReport
{
    /**
     * Most items listed under "needs follow-up".
     */
    private const FOLLOW_UP_LIMIT = 50;

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function build(array $filters, array $period): array
    {
        $now = now();
        $today = today()->toDateString();
        $isHistory = ! empty($filters['series_id']);

        $meetings = Meeting::query()->accessible()
            ->whereBetween('meetings.starts_at', ["{$period['from']} 00:00:00", "{$period['to']} 23:59:59"])
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('meetings.project_id', $filters['project_id']))
            ->when(! empty($filters['company_id']), fn (Builder $q) => $q->where('meetings.company_id', $filters['company_id']))
            ->when($isHistory, fn (Builder $q) => $q->where('meetings.series_id', $filters['series_id']))
            ->with('minutes:id,meeting_id,status,approved_version')
            ->withCount([
                'participants',
                'agendaItems',
                'agendaItems as discussed_items_count' => fn (Builder $q) => $q->whereNotNull('discussion')->where('discussion', '!=', ''),
                'decisions',
                'decisions as implemented_decisions_count' => fn (Builder $q) => $q->where('status', 'implemented'),
                'decisions as reversed_decisions_count' => fn (Builder $q) => $q->where('status', 'reversed'),
                'participants as recorded_attendance_count' => fn (Builder $q) => $q->whereNotNull('attendance'),
                'participants as attended_count' => fn (Builder $q) => $q->where('attendance', 'attended'),
                'participants as no_show_count' => fn (Builder $q) => $q->where('attendance', 'no_show'),
                'feedback',
            ])
            ->withSum('agendaItems as planned_minutes', 'duration_minutes')
            ->withSum('feedback as feedback_rating_sum', 'rating')
            ->orderBy('meetings.starts_at')
            ->get();

        $isHeld = fn (Meeting $meeting) => ! $meeting->isCancelled() && $meeting->ends_at <= $now;
        $held = $meetings->filter($isHeld)->values();
        $actions = MeetingActionItem::query()->whereIn('meeting_id', $held->pluck('id'))
            ->with(['task:id,code,task_status_id,completed_at,due_date', 'task.status:id,name,category', 'assignee:id,name,department_id', 'meeting:id,code,title', 'deferrals', 'escalations'])
            ->withCount('carriedTo')
            ->get()
            ->when(! empty($filters['department_id']), fn (Collection $items) => $items->filter(fn (MeetingActionItem $item) => $item->assignee?->department_id === (int) $filters['department_id']))
            ->each(fn (MeetingActionItem $item) => $item->setAttribute('outcome', $this->actionOutcome($item, $today)));

        $groupKey = fn (Meeting $meeting) => ! $isHistory && $meeting->series_id ? "series-{$meeting->series_id}" : "meeting-{$meeting->id}";
        $rows = $meetings->groupBy($groupKey)
            ->map(function (Collection $group, string $key) use ($isHeld, $actions, $isHistory) {
                $heldInGroup = $group->filter($isHeld);
                $first = $group->first();

                return [
                    'key' => $key,
                    'label' => $group->last()->title,
                    'is_series' => str_starts_with($key, 'series-'),
                    'series_id' => $first->series_id,
                    'starts_at' => $isHistory ? $first->starts_at->toIso8601String() : null,
                    'scheduled' => $group->count(),
                    'cancelled' => $group->filter->isCancelled()->count(),
                    ...$this->quality($heldInGroup),
                    ...$this->execution($actions->whereIn('meeting_id', $heldInGroup->pluck('id')), $heldInGroup),
                ];
            })
            ->when($isHistory, fn (Collection $rows) => $rows->sortBy('starts_at'), fn (Collection $rows) => $rows->sortByDesc('held'))
            ->values();

        return [
            'filters' => [...$period, 'series_id' => $isHistory ? (int) $filters['series_id'] : null],
            'series_title' => $isHistory ? $meetings->last()?->title : null,
            'totals' => [
                'scheduled' => $meetings->count(),
                'cancelled' => $meetings->filter->isCancelled()->count(),
                'upcoming' => $meetings->filter(fn (Meeting $meeting) => ! $meeting->isCancelled() && $meeting->ends_at > $now)->count(),
                ...$this->quality($held),
                ...$this->execution($actions, $held),
            ],
            'trend' => $this->trend($held, $actions, $period),
            'rows' => $rows->all(),
            'follow_up' => $this->followUp($actions, $today),
            'definitions' => [
                'Scope: meetings you can see that start in the period (UTC dates). Held = not cancelled and already over; cancelled meetings are counted apart and left out of every rate. Choosing a series shows each of its meetings.',
                'Meeting quality — Attendance % = participants marked attended ÷ participants with attendance recorded. Agenda covered % = agenda items with discussion notes ÷ agenda items. Minutes approved % = held meetings with approved minutes ÷ held meetings. Over time = planned agenda minutes exceed the scheduled length (actual end times are not recorded).',
                'Feedback — average of 1–5 ratings participants gave after the meeting; response % = answers ÷ participants. Answers are optional and shown only as totals.',
                'Follow-through — action items of held meetings (of people in the chosen department, if any). Due date = the task due date once converted, else the item due date. Done = its task is completed; on time = completed on or before that date. Overdue = not done and past it; items without a due date are never overdue. Carried forward = continued in a later meeting.',
                'Deferred = due date pushed back at least once with a reason; repeatedly deferred = '.config('meetings.follow_up.repeated_deferral_count').' times or more. Escalated = an overdue notice went to the owner or managers for the current due date.',
                'Decisions implemented % = implemented ÷ decisions that were not reversed.',
                'Trend groups held meetings by the week (Saturday start) or, for periods over three months, the month they started.',
            ],
        ];
    }

    /**
     * @return array<int, array<int, string|int|float|null>>
     */
    public function csv(array $data): array
    {
        return [
            ['Meeting', 'Scheduled', 'Held', 'Cancelled', 'Attendance %', 'Agenda covered %', 'Decisions', 'Minutes approved %', 'Over time', 'Feedback (1-5)', 'Feedback responses %', 'Action items', 'Done on time', 'Overdue', 'Deferred', 'Repeatedly deferred', 'Escalated', 'Carried forward', 'Decisions implemented %'],
            ...array_map(fn ($row) => [
                $row['starts_at'] ? substr($row['starts_at'], 0, 10).' '.$row['label'] : $row['label'],
                $row['scheduled'], $row['held'], $row['cancelled'], $row['attendance_percent'], $row['agenda_covered_percent'],
                $row['decisions'], $row['minutes_approved_percent'], $row['over_time'], $row['feedback_average'], $row['feedback_response_percent'],
                $row['actions'], $row['actions_on_time'], $row['actions_overdue'], $row['actions_deferred'], $row['actions_repeatedly_deferred'],
                $row['actions_escalated'], $row['actions_carried'], $row['decisions_implemented_percent'],
            ], $data['rows']),
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    private function quality(Collection $held): array
    {
        $percent = fn (int $part, int $whole) => $whole ? (int) round($part * 100 / $whole) : null;
        $recorded = (int) $held->sum('recorded_attendance_count');
        $answers = (int) $held->sum('feedback_count');

        return [
            'held' => $held->count(),
            'attendance_percent' => $percent((int) $held->sum('attended_count'), $recorded),
            'no_shows' => (int) $held->sum('no_show_count'),
            'agenda_covered_percent' => $percent((int) $held->sum('discussed_items_count'), (int) $held->sum('agenda_items_count')),
            'decisions' => (int) $held->sum('decisions_count'),
            'decisions_per_meeting' => $held->count() ? round($held->sum('decisions_count') / $held->count(), 1) : null,
            'minutes_approved_percent' => $percent($held->filter(fn (Meeting $meeting) => $meeting->minutes?->approved_version !== null || $meeting->minutes?->status === MeetingMinutes::STATUS_APPROVED)->count(), $held->count()),
            'over_time' => $held->filter(fn (Meeting $meeting) => (int) $meeting->planned_minutes > $meeting->durationMinutes())->count(),
            'feedback_average' => $answers ? round($held->sum('feedback_rating_sum') / $answers, 1) : null,
            'feedback_responses' => $answers,
            'feedback_response_percent' => $percent($answers, (int) $held->sum('participants_count')),
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function execution(Collection $actions, Collection $held): array
    {
        $done = $actions->whereIn('outcome', ['on_time', 'late'])->count();
        $decisions = (int) $held->sum('decisions_count') - (int) $held->sum('reversed_decisions_count');
        $repeated = (int) config('meetings.follow_up.repeated_deferral_count');

        return [
            'actions' => $actions->count(),
            'actions_done' => $done,
            'actions_on_time' => $actions->where('outcome', 'on_time')->count(),
            'actions_overdue' => $actions->where('outcome', 'overdue')->count(),
            'actions_carried' => $actions->where('carried_to_count', '>', 0)->count(),
            'actions_deferred' => $actions->where('deferral_count', '>', 0)->count(),
            'actions_repeatedly_deferred' => $actions->where('deferral_count', '>=', $repeated)->count(),
            'actions_escalated' => $actions->filter(fn (MeetingActionItem $item) => $this->escalationLevel($item) !== null)->count(),
            'actions_on_time_percent' => $done ? (int) round($actions->where('outcome', 'on_time')->count() * 100 / $done) : null,
            'decisions_implemented_percent' => $decisions > 0 ? (int) round($held->sum('implemented_decisions_count') * 100 / $decisions) : null,
        ];
    }

    /**
     * Held meetings per week or month, with the figures that show a direction.
     *
     * @param  array{from: string, to: string}  $period
     * @return array{unit: string, buckets: array<int, array<string, mixed>>}
     */
    private function trend(Collection $held, Collection $actions, array $period): array
    {
        $from = CarbonImmutable::parse($period['from']);
        $to = CarbonImmutable::parse($period['to']);
        $unit = $from->diffInDays($to) > 92 ? 'month' : 'week';
        $weekStartsOn = ((int) config('workload.week_starts_on')) % 7;
        $startOf = fn (CarbonImmutable $date) => $unit === 'month'
            ? $date->startOfMonth()
            : $date->subDays(($date->dayOfWeek - $weekStartsOn + 7) % 7)->startOfDay();

        $buckets = [];
        for ($cursor = $startOf($from); $cursor->lte($to); $cursor = $unit === 'month' ? $cursor->addMonth() : $cursor->addWeek()) {
            $buckets[$cursor->toDateString()] = ['from' => $cursor->toDateString(), 'label' => $cursor->format($unit === 'month' ? 'M Y' : 'j M')];
        }
        $byBucket = $held->groupBy(fn (Meeting $meeting) => $startOf(CarbonImmutable::parse($meeting->starts_at))->toDateString());

        return [
            'unit' => $unit,
            'buckets' => collect($buckets)->map(function (array $bucket, string $key) use ($byBucket, $actions) {
                $meetings = $byBucket[$key] ?? collect();
                $quality = $this->quality($meetings);
                $execution = $this->execution($actions->whereIn('meeting_id', $meetings->pluck('id')), $meetings);

                return [
                    ...$bucket,
                    'held' => $quality['held'],
                    'attendance_percent' => $quality['attendance_percent'],
                    'feedback_average' => $quality['feedback_average'],
                    'decisions' => $quality['decisions'],
                    'actions' => $execution['actions'],
                    'actions_on_time_percent' => $execution['actions_on_time_percent'],
                    'actions_overdue' => $execution['actions_overdue'],
                ];
            })->values()->all(),
        ];
    }

    /**
     * Open action items that are overdue or were deferred, most overdue first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function followUp(Collection $actions, string $today): array
    {
        return $actions
            ->filter(fn (MeetingActionItem $item) => $item->outcome === 'overdue' || ($item->outcome === 'open' && $item->deferral_count > 0))
            ->map(fn (MeetingActionItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'meeting' => $item->meeting?->only(['id', 'code', 'title']),
                'owner' => $item->assignee?->name,
                'due_date' => $item->effectiveDueDate(),
                'days_overdue' => $item->outcome === 'overdue' ? (int) CarbonImmutable::parse($item->effectiveDueDate())->diffInDays(CarbonImmutable::parse($today)) : 0,
                'deferral_count' => $item->deferral_count,
                'last_reason' => $item->deferrals->last()?->reason,
                'escalation_level' => $this->escalationLevel($item),
                'task_code' => $item->task?->code,
            ])
            ->sortByDesc('days_overdue')
            ->take(self::FOLLOW_UP_LIMIT)
            ->values()
            ->all();
    }

    private function escalationLevel(MeetingActionItem $item): ?int
    {
        $due = $item->effectiveDueDate();

        return $item->escalations->filter(fn ($row) => $row->due_date->toDateString() === $due)->max('level');
    }

    private function actionOutcome(MeetingActionItem $item, string $today): string
    {
        $due = $item->effectiveDueDate();
        if ($item->task?->status?->category === TaskStatus::CATEGORY_DONE) {
            $completed = $item->task->completed_at ? CarbonImmutable::parse($item->task->completed_at)->toDateString() : null;

            return $due && $completed && $completed > $due ? 'late' : 'on_time';
        }
        if ($item->task?->status?->category === TaskStatus::CATEGORY_CANCELLED) {
            return 'cancelled';
        }

        return $due && $due < $today ? 'overdue' : 'open';
    }
}
