<?php

namespace App\Services\Organization;

use App\Models\Organization\Branch;
use App\Models\Organization\UserBranchScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BranchService
{
    public function getAllBranch(array $data): LengthAwarePaginator
    {
        return Branch::with([
            'company:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->accessible()
            ->dataFilter($data)
            ->orderBy('id', 'desc')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeBranch(array $data): Branch
    {
        $user = auth('api')->user();
        isCompanyAccessible($data['company_id'], $user);
        $branch = DB::transaction(function () use ($data, $user) {
            $branch = Branch::create($data);
            if (! $user->check('all.branch.access')) {
                UserBranchScope::create([
                    'user_id' => $user->id,
                    'branch_id' => $branch->id,
                ]);
                cache()->forget("user:{$user->id}:branches");
                cache()->forget("user:{$user->id}:branch_ids");
            }

            return $branch;
        });

        return $this->loadData($branch);
    }

    public function showBranch(Branch $branch): Branch
    {
        return $this->loadData($branch);
    }

    public function updateBranch(array $data, Branch $branch): Branch
    {
        $user = auth('api')->user();
        isCompanyAccessible($data['company_id'], $user);
        $branch->update($data);

        return $this->loadData($branch);
    }

    public function destroyBranch(Branch $branch): bool
    {
        return $branch->delete();
    }

    public function getAllActiveBranch(): Collection
    {
        return Branch::with([
            'company:id,name',
        ])->where('is_active', true)
            ->accessible()
            ->select('id', 'name', 'company_id')
            ->orderBy('name', 'asc')
            ->get();
    }

    public function getBranchesByCompany(int $companyId): Collection
    {
        return Branch::where('company_id', $companyId)
            ->where('is_active', true)
            ->accessible()
            ->select('id', 'name', 'company_id')
            ->orderBy('name', 'asc')
            ->get();
    }

    private function loadData(Branch $branch): Branch
    {
        return $branch->load([
            'company:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
