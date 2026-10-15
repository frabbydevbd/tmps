<?php

namespace App\Services\Organization;

use App\Models\Organization\Company;
use App\Models\Organization\UserCompanyScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CompanyService
{
    public function getAllCompany(array $data): LengthAwarePaginator
    {
        return Company::with([
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->accessible()
            ->dataFilter($data)
            ->orderBy('id', 'desc')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeCompany(array $data): Company
    {
        if (isset($data['logo'])) {
            $data['logo'] = uploadBase64Image($data['logo'], 300, 150, 'company_', 'images/companies');
        }
        $user = auth('api')->user();
        $company = DB::transaction(function () use ($data, $user) {
            $company = Company::create($data);
            if (! $user->check('all.company.access')) {
                UserCompanyScope::create([
                    'user_id' => $user->id,
                    'company_id' => $company->id,
                ]);
                cache()->forget("user:{$user->id}:companies");
                cache()->forget("user:{$user->id}:company_ids");
            }

            return $company;
        });

        return $this->loadData($company);
    }

    public function showCompany(Company $company): Company
    {
        isCompanyAccessible($company->id);

        return $this->loadData($company);
    }

    public function updateCompany(array $data, Company $company): Company
    {
        isCompanyAccessible($company->id);
        if (isset($data['logo'])) {
            deleteImage($company->logo);
            $data['logo'] = uploadBase64Image($data['logo'], 300, 150, 'company_', 'images/companies');
        } else {
            $data['logo'] = $company->logo;
        }

        $company->update($data);

        return $this->loadData($company);
    }

    public function destroyCompany(Company $company): bool
    {
        isCompanyAccessible($company->id);

        return $company->delete();
    }

    public function getAllActiveCompany(): Collection
    {
        return Company::where('is_active', true)
            ->accessible()
            ->select('id', 'name')
            ->orderBy('id', 'asc')
            ->get();
    }

    private function loadData(Company $company): Company
    {
        return $company->load([
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
