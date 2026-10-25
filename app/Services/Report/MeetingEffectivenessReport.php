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
 * (attendance, agenda, decisions, minutes) and whether what it agreed was
 * carried out (action items and decisions). They are never combined into
 * one score.
 */
final class MeetingEffectivenessReport
{
    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function build(array $filters, array $period): array
    {
        $now = now();
        $today = today()->toDateString();

        $meetings = Meeting::query()->accessible()
            ->whereBetween('meetings.starts_at', ["{$period['from']} 00:00:00", "{$period['to']} 23:59:59"])
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->where('meetings.project_id', $filters['project_id']))
            ->when(! empty($filters['company_id']), fn (Builder $q) => $q->where('meetings.company_id', $filters['company_id']))
            ->with('minutes:id,meeting_id,status,approved_version')
            ->withCount([
                'agendaItems',
                'agendaItems as discussed_items_count' => fn (Builder $q) => $q->whereNotNull('discussion')->where('discussion', '!=', ''),
                'decisions',
                'decisions as implemented_decisions_count' => fn (Builder $q) => $q->where('status', 'implemented'),
                'decisions as reversed_decisions_count' => fn (Builder $q) => $q->where('status', 'reversed'),
                'participants as recorded_attendance_count' => fn (Builder $q) => $q->whereNotNull('attendance'),
                'participants as attended_count' => fn (Builder $q) => $q->where('attendance', 'attended'),
                'participants as no_show_count' => fn (Builder $q) => $q->where('attendance', 'no_show'),
            ])
            ->withSum('agendaItems as planned_minutes', 'duration_minutes')
            ->orderBy('meetings.starts_at')
            ->get();

        $held = $meetings->filter(fn (Meeting $meeting) => ! $meeting->isCancelled() && $meeting->ends_at <= $now)->values();
        $actions = MeetingActionItem::query()->whereIn('meeting_id', $held->pluck('id'))
            ->with('task:id,task_status_id,completed_at,due_date', 'task.status:id,category')
            ->withCount('carriedTo')
            ->get()
            ->each(fn (MeetingActionItem $item) => $item->setAttribute('outcome', $this->actionOutcome($item, $today)));

        $rows = $meetings->groupBy(fn (Meeting $meeting) => $meeting->series_id ? "series-{$meeting->series_id}" : "meeting-{$meeting->id}")
            ->map(function (Collection $group, string $key) use ($now, $actions) {
                $heldInGroup = $group->filter(fn (Meeting $meeting) => ! $meeting->isCancelled() && $meeting->ends_at <= $now);

                return [
                    'key' => $key,
                    'label' => $group->last()->title,
                    'is_series' => str_starts_with($key, 'series-'),
                    'scheduled' => $group->count(),
                    'cancelled' => $group->filter->isCancelled()->count(),
                    ...$this->quality($heldInGroup),
                    ...$this->execution($actions->whereIn('meeting_id', $heldInGroup->pluck('id')), $heldInGroup),
                ];
            })
            ->sortByDesc('held')->values();

        return [
            'filters' => $period,
            'totals' => [
                'scheduled' => $meetings->count(),
                'cancelled' => $meetings->filter->isCancelled()->count(),
                'upcoming' => $meetings->filter(fn (Meeting $meeting) => ! $meeting->isCancelled() && $meeting->ends_at > $now)->count(),
                ...$this->quality($held),
                ...$this->execution($actions, $held),
            ],
            'rows' => $rows->all(),
            'definitions' => [
                'Scope: meetings you can see that start in the period (UTC dates). Held = not cancelled and already over; cancelled meetings are counted apart and left out of every rate.',
                'Meeting quality — Attendance % = participants marked attended ÷ participants with attendance recorded. Agenda covered % = agenda items with discussion notes ÷ agenda items. Minutes approved % = held meetings with approved minutes ÷ held meetings. Over time = planned agenda minutes exceed the scheduled length (actual end times are not recorded).',
                'Follow-through — action items of held meetings. Done = its task is completed; on time = completed on or before the action item due date (or the task due date). Overdue = not done and past its due date; items without a due date are never overdue. Carried forward = continued in a later meeting.',
                'Decisions implemented % = implemented ÷ decisions that were not reversed.',
                'Participant feedback is not collected yet, so it is not part of this report.',
            ],
        ];
    }

    /**
     * @return array<int, array<int, string|int|null>>
     */
    public function csv(array $data): array
    {
        return [
            ['Meeting', 'Scheduled', 'Held', 'Cancelled', 'Attendance %', 'Agenda covered %', 'Decisions', 'Minutes approved %', 'Over time', 'Action items', 'Done on time', 'Overdue', 'Carried forward', 'Decisions implemented %'],
            ...array_map(fn ($row) => [
                $row['label'], $row['scheduled'], $row['held'], $row['cancelled'], $row['attendance_percent'], $row['agenda_covered_percent'],
                $row['decisions'], $row['minutes_approved_percent'], $row['over_time'], $row['actions'], $row['actions_on_time'],
                $row['actions_overdue'], $row['actions_carried'], $row['decisions_implemented_percent'],
            ], $data['rows']),
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function quality(Collection $held): array
    {
        $percent = fn (int $part, int $whole) => $whole ? (int) round($part * 100 / $whole) : null;
        $recorded = (int) $held->sum('recorded_attendance_count');

        return [
            'held' => $held->count(),
            'attendance_percent' => $percent((int) $held->sum('attended_count'), $recorded),
            'no_shows' => (int) $held->sum('no_show_count'),
            'agenda_covered_percent' => $percent((int) $held->sum('discussed_items_count'), (int) $held->sum('agenda_items_count')),
            'decisions' => (int) $held->sum('decisions_count'),
            'decisions_per_meeting' => $held->count() ? round($held->sum('decisions_count') / $held->count(), 1) : null,
            'minutes_approved_percent' => $percent($held->filter(fn (Meeting $meeting) => $meeting->minutes?->approved_version !== null || $meeting->minutes?->status === MeetingMinutes::STATUS_APPROVED)->count(), $held->count()),
            'over_time' => $held->filter(fn (Meeting $meeting) => (int) $meeting->planned_minutes > $meeting->durationMinutes())->count(),
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function execution(Collection $actions, Collection $held): array
    {
        $done = $actions->whereIn('outcome', ['on_time', 'late'])->count();
        $decisions = (int) $held->sum('decisions_count') - (int) $held->sum('reversed_decisions_count');

        return [
            'actions' => $actions->count(),
            'actions_done' => $done,
            'actions_on_time' => $actions->where('outcome', 'on_time')->count(),
            'actions_overdue' => $actions->where('outcome', 'overdue')->count(),
            'actions_carried' => $actions->where('carried_to_count', '>', 0)->count(),
            'actions_on_time_percent' => $done ? (int) round($actions->where('outcome', 'on_time')->count() * 100 / $done) : null,
            'decisions_implemented_percent' => $decisions > 0 ? (int) round($held->sum('implemented_decisions_count') * 100 / $decisions) : null,
        ];
    }

    private function actionOutcome(MeetingActionItem $item, string $today): string
    {
        $due = $item->due_date?->toDateString() ?? $item->task?->due_date?->toDateString();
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
