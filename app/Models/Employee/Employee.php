<?php

namespace App\Models\Employee;

use App\Models\Authorization\Role;
use App\Models\Configaration\Gender;
use App\Models\Organization\Branch;
use App\Models\Organization\Company;
use App\Models\Organization\Department;
use App\Models\Organization\Designation;
use App\Models\Organization\Team;
use App\Models\User;
use App\Traits\CompanyBranchAccessScope;
use App\Traits\HasActiveScope;
use App\Traits\TracksEmployeeActions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    use CompanyBranchAccessScope, HasActiveScope, HasFactory, TracksEmployeeActions;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_auth' => 'boolean',
            'date_of_birth' => 'date',
            'joining_at' => 'date',
            'probation_started_at' => 'date',
            'permanent_confirmed_at' => 'date',
            'resigned_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $employee): void {
            $employee->name = trim($employee->first_name.' '.$employee->last_name);
        });
    }

    public function getAccessTokenAttribute()
    {
        $user = app()->bound('access.employee.user')
           ? app('access.employee.user')
           : auth('api')->user();

        $data = [];
        $data['uid'] = $user->id;
        $data['id'] = $this->id;
        $data['ti'] = Carbon::now()->timestamp;

        return encrypt($data);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withoutGlobalScope('company');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScope('company');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)
            ->withoutGlobalScope('company')
            ->withoutGlobalScope('branch');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id')->withoutGlobalScope('company');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)
            ->withoutGlobalScope('company')
            ->withoutGlobalScope('branch');
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(Gender::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function ($q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where(function ($sq) use ($data) {
                    $sq->where('name', 'like', '%'.$data['search_data'].'%')
                        ->orWhere('email', 'like', '%'.$data['search_data'].'%')
                        ->orWhere('code', 'like', '%'.$data['search_data'].'%');
                });
            }
            if (! empty($data['is_active'])) {
                $q->where('is_active', $data['is_active'] == 1 ? true : false);
            }
        });
    }
}
