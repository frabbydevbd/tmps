<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        cache()->forget("role:1:permissions");
        $role = Role::firstOrCreate([
            'name' => "System Admin",
        ], [
            'created_by' => 1,
            'is_deletable' => false,
        ]);
        $permissions = Permission::pluck('id');
        $role->permissions()->sync($permissions);
    }
}
