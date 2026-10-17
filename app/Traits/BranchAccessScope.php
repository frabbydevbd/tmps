<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait BranchAccessScope
{
    public static function bootBranchAccessScope(): void
    {
        static::addGlobalScope('branch', function (Builder $builder) {
            $user = auth('api')->user();
            if ($user && ! $user->check('all.branch.access')) {
                $builder->whereIn('branch_id', getMyBranchIds($user->id))->orWhereNull('branch_id');
            }
        });
    }
}
