<?php

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->user = createUser();
    $this->user->role->permissions()->sync(Permission::pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
});

test('can create a role with permissions', function () {
    $permissionIds = Permission::whereIn('slug', ['gender.access', 'gender.create'])->pluck('id')->all();

    $response = $this->postJson(route('role.store'), [
        'name' => 'Gender Manager',
        'is_active' => true,
        'permissions' => $permissionIds,
    ]);

    $response->assertOk()->assertJsonPath('data.name', 'Gender Manager');

    $role = Role::where('name', 'Gender Manager')->first();
    expect($role->permissions()->pluck('permissions.id')->sort()->values()->all())
        ->toBe(collect($permissionIds)->sort()->values()->all());
});

test('can create a role without permissions', function () {
    $this->postJson(route('role.store'), [
        'name' => 'Empty Role',
        'is_active' => true,
    ])->assertOk();

    $this->assertDatabaseHas('roles', ['name' => 'Empty Role']);
});

test('can update a role and its permissions', function () {
    $role = Role::factory()->create();
    $this->user->role->subRoles()->attach($role->id);
    cache()->forget("employee:{$this->user->role_id}:role_ids");
    $permissionId = Permission::where('slug', 'gender.access')->value('id');

    $this->putJson(route('role.update', $role->id), [
        'name' => 'Renamed Role',
        'is_active' => true,
        'permissions' => [$permissionId],
    ])->assertOk();

    expect($role->fresh()->name)->toBe('Renamed Role')
        ->and($role->permissions()->pluck('permissions.id')->all())->toBe([$permissionId]);
});

test('updating a role clears the cached permissions of every role that can assign it', function () {
    $role = Role::factory()->create();
    $otherParentRole = Role::factory()->create();
    $this->user->role->subRoles()->attach($role->id);
    $otherParentRole->subRoles()->attach($role->id);
    cache()->forget("employee:{$this->user->role_id}:role_ids");

    getMyPermissions($role->id);
    getMyAllPermissionIds($otherParentRole->id);
    getMyRoleIds($otherParentRole->id);

    $this->putJson(route('role.update', $role->id), [
        'name' => 'Renamed Role',
        'is_active' => true,
        'permissions' => [Permission::where('slug', 'gender.access')->value('id')],
    ])->assertOk();

    expect(cache()->has("role:{$role->id}:permissions"))->toBeFalse()
        ->and(cache()->has("role:{$otherParentRole->id}:permission_all_ids"))->toBeFalse()
        ->and(cache()->has("employee:{$otherParentRole->id}:role_ids"))->toBeFalse();
});

test('deleting a role clears the cached assignable roles of every role that could assign it', function () {
    $role = Role::factory()->create();
    $otherParentRole = Role::factory()->create();
    $this->user->role->subRoles()->attach($role->id);
    $otherParentRole->subRoles()->attach($role->id);
    cache()->forget("employee:{$this->user->role_id}:role_ids");

    expect(getMyRoleIds($otherParentRole->id))->toContain($role->id);

    $this->deleteJson(route('role.destroy', $role->id))->assertOk();

    expect(getMyRoleIds($otherParentRole->id))->not->toContain($role->id);
});
