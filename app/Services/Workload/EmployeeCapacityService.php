<?php

namespace App\Services\Workload;

use App\Models\Employee\Employee;
use App\Models\Workload\EmployeeCapacity;
use Illuminate\Support\Collection;

final class EmployeeCapacityService
{
    public function __construct(protected WorkloadService $workloadService) {}

    /**
     * The employee's capacity history, newest first, with the schedule that
     * applies today and the organization default.
     *
     * @return array{records: Collection<int, EmployeeCapacity>, current: array<string, mixed>, default: array<string, mixed>}
     */
    public function getAllEmployeeCapacity(Employee $employee): array
    {
        $this->workloadService->assertVisible($employee->id);

        $records = EmployeeCapacity::with(['createdBy:id,name,image,email', 'updatedBy:id,name,image,email'])
            ->where('employee_id', $employee->id)
            ->orderByDesc('effective_from')
            ->get();

        return [
            'records' => $records,
            'current' => $this->workloadService->describeSchedule(
                $this->workloadService->capacityOn($records->sortBy('effective_from')->values(), today(), $employee->id),
            ),
            'default' => $this->workloadService->describeSchedule(EmployeeCapacity::fallback($employee->id)),
        ];
    }

    public function storeEmployeeCapacity(Employee $employee, array $data): EmployeeCapacity
    {
        $this->workloadService->assertVisible($employee->id);

        $capacity = EmployeeCapacity::create([...$this->normalize($data), 'employee_id' => $employee->id]);

        return $capacity->load(['createdBy:id,name,image,email', 'updatedBy:id,name,image,email']);
    }

    public function updateEmployeeCapacity(array $data, EmployeeCapacity $capacity): EmployeeCapacity
    {
        $this->workloadService->assertVisible($capacity->employee_id);

        $capacity->update($this->normalize($data));

        return $capacity->load(['createdBy:id,name,image,email', 'updatedBy:id,name,image,email']);
    }

    public function destroyEmployeeCapacity(EmployeeCapacity $capacity): void
    {
        $this->workloadService->assertVisible($capacity->employee_id);

        $capacity->delete();
    }

    /**
     * Keep working days unique and in week order starting from the configured
     * first day, so records compare and display consistently.
     *
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $weekStart = (int) config('workload.week_starts_on');
        $days = array_values(array_unique(array_map('intval', $data['working_days'])));
        usort($days, fn (int $a, int $b) => (($a - $weekStart + 7) % 7) <=> (($b - $weekStart + 7) % 7));

        return [
            'effective_from' => $data['effective_from'],
            'daily_minutes' => (int) $data['daily_minutes'],
            'working_days' => $days,
            'note' => $data['note'] ?? null,
        ];
    }
}
