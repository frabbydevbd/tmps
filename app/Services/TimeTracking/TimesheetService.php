<?php

namespace App\Services\TimeTracking;

use App\Exceptions\ApiException;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\TimeTracking\TimeEntry;
use App\Models\TimeTracking\TimeLock;
use App\Models\TimeTracking\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly timesheets and locked periods.
 *
 * A person submits a week; an approver approves it or sends it back with a
 * note, and may reopen an approved week with a reason. Approvers are
 * superiors of the person's department or team who hold timesheet.approve,
 * or all.timesheet.access holders within their company scope; nobody
 * approves their own week. Time in a submitted or approved week, or on or
 * before the company's lock date, cannot be logged, changed or removed.
 */
final class TimesheetService
{
    public static function weekStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay()->startOfWeek(((int) config('workload.week_starts_on')) % 7);
    }

    /**
     * Refuse changes to time on this date for this person when the period is closed.
     */
    public static function assertOpen(int $employeeId, string $workDate): void
    {
        $companyId = Employee::withoutGlobalScopes()->whereKey($employeeId)->value('company_id');
        $lockedUntil = TimeLock::lockedUntil($companyId);
        if ($lockedUntil && $workDate <= $lockedUntil) {
            throw ValidationException::withMessages(['work_date' => 'Time up to '.CarbonImmutable::parse($lockedUntil)->format('j M Y').' is locked.']);
        }

        $sheet = Timesheet::query()
            ->where('employee_id', $employeeId)
            ->where('week_start', self::weekStart($workDate)->toDateString())
            ->first();
        if ($sheet?->isLocked()) {
            throw ValidationException::withMessages(['work_date' => "This week's timesheet is ".strtolower(Timesheet::STATUSES[$sheet->status]).'. Ask your approver to reopen it to change its time.']);
        }
    }

    /**
     * The signed-in person's week: status, totals, history and what they may do.
     *
     * @return array<string, mixed>
     */
    public function mine(?string $date): array
    {
        $employeeId = $this->employeeId();
        $start = self::weekStart($date ?? today()->toDateString());
        $sheet = Timesheet::query()->where('employee_id', $employeeId)->where('week_start', $start->toDateString())
            ->with(['activities.user:id,name', 'decidedBy:id,name'])->first();
        $minutes = $this->weekMinutes($employeeId, $start);
        $status = $sheet?->status ?? Timesheet::STATUS_DRAFT;
        $companyId = Employee::withoutGlobalScopes()->whereKey($employeeId)->value('company_id');

        return [
            'week_start' => $start->toDateString(),
            'week_end' => $start->addDays(6)->toDateString(),
            'status' => ['value' => $status, 'label' => Timesheet::STATUSES[$status]],
            'logged_minutes' => $minutes,
            'submitted_minutes' => $sheet?->total_minutes,
            'note' => $sheet?->note,
            'decidedBy' => $sheet?->decidedBy?->only(['id', 'name']),
            'decided_at' => $sheet?->decided_at,
            'locked_until' => TimeLock::lockedUntil($companyId),
            'can_submit' => in_array($status, [Timesheet::STATUS_DRAFT, Timesheet::STATUS_REJECTED], true) && $minutes > 0 && $start->lte(today()),
            'can_withdraw' => $status === Timesheet::STATUS_SUBMITTED,
            'history' => $sheet ? $this->history($sheet) : [],
        ];
    }

    public function submit(string $weekStart, ?string $note): array
    {
        $employeeId = $this->employeeId();
        $start = self::weekStart($weekStart);
        if ($start->gt(today())) {
            throw new ApiException('A week that has not started cannot be submitted.', 422);
        }

        DB::transaction(function () use ($employeeId, $start, $note) {
            $sheet = $this->lockedSheet($employeeId, $start);
            if ($sheet->isLocked()) {
                throw new ApiException('This week is already '.strtolower(Timesheet::STATUSES[$sheet->status]).'.', 422);
            }
            $minutes = $this->weekMinutes($employeeId, $start);
            if ($minutes === 0) {
                throw new ApiException('Log some time this week before submitting it.', 422);
            }
            $sheet->forceFill([
                'status' => Timesheet::STATUS_SUBMITTED,
                'total_minutes' => $minutes,
                'submitted_at' => now(),
                'decided_at' => null,
                'decided_by' => null,
                'note' => null,
            ])->save();
            $this->record($sheet, 'submitted', $note);
        });

        return $this->mine($start->toDateString());
    }

    /**
     * Take a submitted week back before anyone decides on it.
     */
    public function withdraw(string $weekStart): array
    {
        $employeeId = $this->employeeId();
        $start = self::weekStart($weekStart);

        DB::transaction(function () use ($employeeId, $start) {
            $sheet = $this->lockedSheet($employeeId, $start);
            if ($sheet->status !== Timesheet::STATUS_SUBMITTED) {
                throw new ApiException('Only a submitted week can be taken back.', 422);
            }
            $sheet->forceFill(['status' => Timesheet::STATUS_DRAFT])->save();
            $this->record($sheet, 'withdrawn');
        });

        return $this->mine($start->toDateString());
    }

    /**
     * Weeks of the people the user approves, submitted ones first.
     */
    public function approvals(array $data): LengthAwarePaginator
    {
        $user = auth('api')->user();
        $sheets = Timesheet::query()
            ->with(['employee:id,name,code,image,company_id,department_id,team_id', 'employee.department:id,name', 'decidedBy:id,name'])
            ->where(fn (Builder $query) => $this->scopeApprovable($query, $user))
            ->where('employee_id', '!=', $user->employee_id ?? 0)
            ->when(! empty($data['status']), fn (Builder $query) => $query->whereIn('status', (array) $data['status']))
            ->when(empty($data['status']), fn (Builder $query) => $query->where('status', '!=', Timesheet::STATUS_DRAFT))
            ->orderByRaw("CASE status WHEN 'submitted' THEN 0 ELSE 1 END")
            ->orderByDesc('week_start')
            ->paginate($data['paginate'] ?? config('app.paginate') ?? 25);

        return $sheets;
    }

    /**
     * A week with its entries, for its owner or an approver.
     *
     * @return array<string, mixed>
     */
    public function show(Timesheet $sheet): array
    {
        $user = auth('api')->user();
        $isOwner = $user->employee_id === $sheet->employee_id;
        if (! $isOwner && ! $this->canApprove($user, $sheet)) {
            throw new ApiException('Data not found.', 404);
        }

        $start = CarbonImmutable::parse($sheet->week_start);
        $entries = TimeEntry::with(['task:id,code,title', 'project:id,code,name'])
            ->where('employee_id', $sheet->employee_id)
            ->whereBetween('work_date', [$start->toDateString(), $start->addDays(6)->toDateString()])
            ->orderBy('work_date')->orderBy('id')->get();
        $sheet->load(['employee:id,name,code', 'decidedBy:id,name']);

        return [
            'id' => $sheet->id,
            'employee' => $sheet->employee?->only(['id', 'name', 'code']),
            'week_start' => $start->toDateString(),
            'week_end' => $start->addDays(6)->toDateString(),
            'status' => ['value' => $sheet->status, 'label' => Timesheet::STATUSES[$sheet->status]],
            'submitted_minutes' => $sheet->total_minutes,
            'logged_minutes' => (int) $entries->sum('minutes'),
            'billable_minutes' => (int) $entries->where('is_billable', true)->sum('minutes'),
            'note' => $sheet->note,
            'entries' => $entries->map(fn (TimeEntry $entry) => [
                'id' => $entry->id,
                'work_date' => $entry->work_date->toDateString(),
                'minutes' => $entry->minutes,
                'is_billable' => $entry->is_billable,
                'description' => $entry->description,
                'task' => $entry->task?->only(['id', 'code', 'title']),
                'project' => $entry->project?->only(['id', 'code', 'name']),
            ])->values()->all(),
            'abilities' => [
                'approve' => $sheet->status === Timesheet::STATUS_SUBMITTED && $this->canApprove($user, $sheet),
                'reopen' => $sheet->status === Timesheet::STATUS_APPROVED && $this->canApprove($user, $sheet),
            ],
            'history' => $this->history($sheet),
        ];
    }

    public function approve(Timesheet $sheet): array
    {
        return $this->decide($sheet, Timesheet::STATUS_SUBMITTED, Timesheet::STATUS_APPROVED, 'approved', null);
    }

    public function reject(Timesheet $sheet, string $note): array
    {
        return $this->decide($sheet, Timesheet::STATUS_SUBMITTED, Timesheet::STATUS_REJECTED, 'rejected', $note);
    }

    /**
     * Open an approved week for corrections. The approval stays in the history.
     */
    public function reopen(Timesheet $sheet, string $note): array
    {
        return $this->decide($sheet, Timesheet::STATUS_APPROVED, Timesheet::STATUS_DRAFT, 'reopened', $note);
    }

    /**
     * Current lock date per company the user can reach, with recent changes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function locks(): array
    {
        $user = auth('api')->user();
        $companies = Company::query()->where('is_active', true)
            ->when(! $user->check('all.company.access'), fn ($query) => $query->whereIn('id', getMyCompanyIds($user->id) ?: [0]))
            ->orderBy('name')->get(['id', 'name']);

        return $companies->map(fn ($company) => [
            'company' => $company->only(['id', 'name']),
            'locked_until' => TimeLock::lockedUntil($company->id),
            'history' => TimeLock::query()->with('createdBy:id,name')->where('company_id', $company->id)
                ->orderByDesc('id')->limit(5)->get()->map(fn (TimeLock $lock) => [
                    'locked_until' => $lock->locked_until?->toDateString(),
                    'reason' => $lock->reason,
                    'by' => $lock->createdBy?->name,
                    'at' => $lock->created_at,
                ])->all(),
        ])->values()->all();
    }

    /**
     * Set a company's lock date (null unlocks). Each change is a new row.
     */
    public function setLock(int $companyId, ?string $lockedUntil, ?string $reason): array
    {
        isCompanyAccessible($companyId, auth('api')->user());
        if ($lockedUntil && $lockedUntil >= today()->toDateString()) {
            throw ValidationException::withMessages(['locked_until' => 'Only past days can be locked.']);
        }

        TimeLock::create([
            'company_id' => $companyId,
            'locked_until' => $lockedUntil,
            'reason' => $reason,
            'created_by' => auth('api')->id(),
            'created_at' => now(),
        ]);

        return $this->locks();
    }

    public function canApprove(User $user, Timesheet $sheet): bool
    {
        if ($user->employee_id === $sheet->employee_id) {
            return false;
        }

        return Timesheet::query()->whereKey($sheet->id)->where(fn (Builder $query) => $this->scopeApprovable($query, $user))->exists();
    }

    /**
     * Sheets of people the user may approve.
     */
    private function scopeApprovable(Builder $query, User $user): void
    {
        $departmentIds = $user->employee_id ? getMyDepartmentIds($user->employee_id) : [];
        $teamIds = $user->employee_id ? getMyTeamIds($user->employee_id) : [];
        $superior = $user->check('timesheet.approve') && ($departmentIds || $teamIds);
        $admin = $user->check('all.timesheet.access');

        if (! $superior && ! $admin) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('employee', function (Builder $employees) use ($user, $departmentIds, $teamIds, $superior, $admin) {
            $employees->withoutGlobalScopes()->where(function (Builder $q) use ($user, $departmentIds, $teamIds, $superior, $admin) {
                if ($superior) {
                    $q->orWhereIn('department_id', $departmentIds ?: [0])->orWhereIn('team_id', $teamIds ?: [0]);
                }
                if ($admin) {
                    $q->orWhere(fn (Builder $scoped) => $user->check('all.company.access')
                        ? $scoped->whereNotNull('employees.id')
                        : $scoped->whereIn('company_id', getMyCompanyIds($user->id) ?: [0]));
                }
            });
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decide(Timesheet $sheet, string $from, string $to, string $event, ?string $note): array
    {
        $user = auth('api')->user();
        if (! $this->canApprove($user, $sheet)) {
            throw new ApiException('You do not approve this person\'s time.', 403);
        }

        DB::transaction(function () use ($sheet, $from, $to, $event, $note, $user) {
            $locked = Timesheet::query()->whereKey($sheet->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== $from) {
                throw new ApiException('This week is '.strtolower(Timesheet::STATUSES[$locked->status]).' and cannot be '.$event.'.', 422);
            }
            $sheet->forceFill([
                'status' => $to,
                'decided_at' => now(),
                'decided_by' => $user->id,
                'note' => $note,
            ])->save();
            $this->record($sheet, $event, $note);
        });

        return $this->show($sheet->refresh());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function history(Timesheet $sheet): array
    {
        return $sheet->activities()->with('user:id,name')->get()->map(fn ($activity) => [
            'event' => $activity->event,
            'user' => $activity->user?->name,
            'total_minutes' => $activity->total_minutes,
            'note' => $activity->note,
            'at' => $activity->created_at,
        ])->all();
    }

    private function record(Timesheet $sheet, string $event, ?string $note = null): void
    {
        $sheet->activities()->create([
            'user_id' => auth('api')->id(),
            'event' => $event,
            'total_minutes' => $sheet->total_minutes,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function lockedSheet(int $employeeId, CarbonImmutable $start): Timesheet
    {
        Timesheet::query()->firstOrCreate(['employee_id' => $employeeId, 'week_start' => $start->toDateString()]);

        return Timesheet::query()->where('employee_id', $employeeId)->where('week_start', $start->toDateString())->lockForUpdate()->firstOrFail();
    }

    private function weekMinutes(int $employeeId, CarbonImmutable $start): int
    {
        return (int) TimeEntry::query()->where('employee_id', $employeeId)
            ->whereBetween('work_date', [$start->toDateString(), $start->addDays(6)->toDateString()])
            ->sum('minutes');
    }

    private function employeeId(): int
    {
        $employeeId = auth('api')->user()->employee_id;
        if (! $employeeId) {
            throw new ApiException('Your account is not linked to an employee, so you have no timesheet.', 403);
        }

        return $employeeId;
    }
}
