<?php

namespace App\Services\Employee\Employee;

use App\Models\Employee\Employee;
use App\Models\Organization\UserBranchScope;
use App\Models\Organization\UserCompanyScope;
use App\Models\User;
use App\Notifications\Employee\EmployeeWelcomeNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class EmployeeService
{
    public function getAllEmployee(array $data): LengthAwarePaginator
    {
        return Employee::with([
            'role:id,name',
            'createdBy:id,name,image,code',
            'updatedBy:id,name,image,code',
        ])
            ->dataFilter($data)
            ->orderBy('id', 'desc')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeEmployee(array $data): Employee
    {
        $companyIds = $data['company_id'] ?? [];
        $branchIds = $data['branch_id'] ?? [];
        unset($data['company_id'], $data['branch_id']);
        $user = auth('api')->user();

        foreach ($companyIds as $companyId) {
            isCompanyAccessible($companyId, $user);
        }

        foreach ($branchIds as $branchId) {
            isBranchAccessible($branchId, $user);
        }

        if (! empty($data['image'])) {
            $data['image'] = uploadBase64Image($data['image'], 400, 400, 'employee_', 'images/employees');
        }

        $data['created_by_user_id'] = $user->id;

        $employee = DB::transaction(function () use ($data, $companyIds, $branchIds) {
            $employee = Employee::create($data);

            if (! empty($data['is_auth'])) {
                $user = User::updateOrCreate([
                    'email' => $employee->email,
                ], [
                    'role_id' => $data['role_id'],
                    'employee_id' => $employee->id,
                    'name' => $employee->name,
                    'username' => $employee->code,
                    'image' => $employee->image,
                    'password' => Hash::make(Str::random(40)),
                    'is_active' => $employee->is_active,
                ]);

                foreach ($companyIds as $companyId) {
                    UserCompanyScope::create([
                        'user_id' => $user->id,
                        'company_id' => $companyId,
                    ]);
                }

                foreach ($branchIds as $branchId) {
                    UserBranchScope::create([
                        'user_id' => $user->id,
                        'branch_id' => $branchId,
                    ]);
                }

                cache()->forget("user:{$user->id}:companies");
                cache()->forget("user:{$user->id}:company_ids");
                cache()->forget("user:{$user->id}:branches");
                cache()->forget("user:{$user->id}:branch_ids");

                Password::sendResetLink(
                    [
                        'email' => $user->email,
                        'is_active' => true,
                    ],
                    fn (User $user, string $token) => $user->notify(new EmployeeWelcomeNotification($token))
                );
            }

            return $employee;
        });

        return $this->loadData($employee);
    }

    public function updateEmployee(int $employeeId, array $data): Employee
    {
        $employee = Employee::findOrFail($employeeId);

        return DB::transaction(function () use ($employee, $data) {
            $employee->update($data);
            $user = User::where('employee_id', $employee->id)->first();
            if ($user) {
                $user->update([
                    'is_active' => $data['is_active'] && $employee->is_auth,
                ]);
            }

            return $employee;
        });
    }

    public function showEmployee(Employee $employee): Employee
    {
        $employee->setAppends(['access_token']);

        return $employee->load([
            'company:id,name,logo',
            'role:id,name',
            'branch:id,name',
            'department:id,name',
            'designation:id,name',
            'team:id,name',
            'gender:id,name',
            'manager:id,name,code,image',
            'createdBy:id,name,code,image',
        ]);
    }

    private function loadData(Employee $employee): Employee
    {
        return $employee->load([
            'role:id,name',
            'createdBy:id,name,image,code',
            'updatedBy:id,name,image,code',
        ]);
    }
}
