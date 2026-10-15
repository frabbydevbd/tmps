<?php

namespace App\Services\Organization;

use App\Models\Organization\Team;
use App\Models\Organization\TeamSuperior;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TeamService
{
    public function getAllTeam(array $data): LengthAwarePaginator
    {
        return Team::with([
            'company:id,name',
            'branch:id,name',
            'department:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ])
            ->accessible()
            ->dataFilter($data)
            ->orderBy('id', 'desc')
            ->paginate($data['paginate'] ?? config('app.paginate'));
    }

    public function storeTeam(array $data): Team
    {
        $user = auth('api')->user();
        isCompanyBranchAccessible([
            'company' => $data['company_id'],
            'branch' => $data['branch_id'] ?? null,
        ], $user);

        return DB::transaction(function () use ($data, $user) {
            $team = Team::create($data);

            if (! $user->check('all.team.access') && ! empty($user->employee_id)) {
                TeamSuperior::create([
                    'team_id' => $team->id,
                    'employee_id' => $user->employee_id,
                    'type' => 2,
                    'other' => 'Admin',
                ]);
                cache()->forget("employee:{$user->employee_id}:teams");
                cache()->forget("employee:{$user->employee_id}:team_ids");
            }

            return $this->loadData($team);
        });
    }

    public function showTeam(Team $team): Team
    {
        return $this->loadData($team);
    }

    public function updateTeam(array $data, Team $team): Team
    {
        isCompanyBranchAccessible([
            'company' => $data['company_id'],
            'branch' => $data['branch_id'] ?? null,
        ]);
        $team->update($data);

        return $this->loadData($team);
    }

    public function destroyTeam(Team $team): bool
    {
        return $team->delete();
    }

    public function getAllActiveTeam(): Collection
    {
        return Team::where('is_active', true)
            ->accessible()
            ->select('id', 'name', 'company_id', 'branch_id', 'department_id')
            ->orderBy('name', 'asc')
            ->get();
    }

    private function loadData(Team $team): Team
    {
        return $team->load([
            'company:id,name',
            'branch:id,name',
            'department:id,name',
            'createdBy:id,name,image,email',
            'updatedBy:id,name,image,email',
        ]);
    }
}
