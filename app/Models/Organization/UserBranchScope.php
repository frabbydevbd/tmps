<?php

namespace App\Models\Organization;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserBranchScope extends Model
{
   use HasFactory, TracksUserActions;

   protected $guarded = ['id'];
}
