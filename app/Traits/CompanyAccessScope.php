<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait CompanyAccessScope
{
    public static function bootCompanyAccessScope(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $user = auth('api')->user();
            if ($user && ! $user->check('all.company.access')) {
                $builder->whereIn('company_id', getMyCompanyIds($user->id))->orWhereNull('company_id');
            }
        });
    }
}
