<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait BranchAccessScope
{
    protected static function booted(): void
    {
        static::addGlobalScope('branch', function (Builder $builder) {
            $user = auth('api')->user();
            if ($user && ! $user->check('all.branch.access')) {
                $builder->whereIn('branch_id', getMyBranchIds($user->id))->orWhereNull('branch_id');
            }
        });
    }
}
