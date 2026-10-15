<?php

namespace App\Services\Organization;

use App\Models\Organization\Department;
use App\Models\Organization\DepartmentSuperior;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DepartmentService
{
    public function getAllDepartment(array $data): LengthAwarePaginator
    {
        return Department::with([
            'company:id,name',
            'branch:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->accessible()
            ->dataFilter($data)
            ->orderBy('id', 'desc')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeDepartment(array $data): Department
    {
        $user = auth('api')->user();
        isCompanyBranchAccessible([
            'company' => $data['company_id'],
            'branch' => $data['branch_id'] ?? null,
        ], $user);

        return DB::transaction(function () use ($data, $user) {
            $department = Department::create($data);

            if (! $user->check('all.department.access') && ! empty($user->employee_id)) {
                DepartmentSuperior::create([
                    'department_id' => $department->id,
                    'employee_id' => $user->employee_id,
                    'type' => 2,
                    'other' => 'Admin',
                ]);
                cache()->forget("employee:{$user->employee_id}:departments");
                cache()->forget("employee:{$user->employee_id}:department_ids");
            }

            return $this->loadData($department);
        });
    }

    public function showDepartment(Department $department): Department
    {
        return $this->loadData($department);
    }

    public function updateDepartment(array $data, Department $department): Department
    {
        isCompanyBranchAccessible([
            'company' => $data['company_id'],
            'branch' => $data['branch_id'] ?? null,
        ]);
        $department->update($data);

        return $this->loadData($department);
    }

    public function destroyDepartment(Department $department): bool
    {
        return $department->delete();
    }

    public function getAllActiveDepartment(): Collection
    {
        return Department::where('is_active', true)
            ->accessible()
            ->select('id', 'name', 'company_id', 'branch_id')
            ->orderBy('name', 'asc')
            ->get();
    }

    private function loadData(Department $department): Department
    {
        return $department->load([
            'company:id,name',
            'branch:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
