<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait CompanyBranchAccessScope
{
    public static function bootCompanyBranchAccessScope(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $user = auth('api')->user();
            if ($user && ! $user->check('all.company.access')) {
                $builder->where(function ($q) use ($user) {
                    $q->whereIn('company_id', getMyCompanyIds($user->id))->orWhereNull('company_id');
                });
            }
        });

        static::addGlobalScope('branch', function (Builder $builder) {
            $user = auth('api')->user();
            if ($user && ! $user->check('all.branch.access')) {
                $builder->where(function ($q) use ($user) {
                    $q->whereIn('branch_id', getMyBranchIds($user->id))->orWhereNull('branch_id');
                });
            }
        });
    }
}
