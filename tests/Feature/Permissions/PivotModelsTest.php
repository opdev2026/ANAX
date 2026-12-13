<?php

use App\Models\ModelHasPermission;
use App\Models\ModelHasRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleHasPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('assigns, checks and removes roles through the custom pivot', function () {
    $user = User::factory()->create();
    $seller = Role::query()->where('name', 'seller')->firstOrFail();

    $user->assignRole($seller);

    expect($user->hasRole('seller'))->toBeTrue()
        ->and($user->roles->first()->pivot)->toBeInstanceOf(ModelHasRole::class);

    $user->removeRole($seller);

    expect($user->fresh()->hasRole('seller'))->toBeFalse();
});

it('gives pivot rows their own id', function () {
    $user = userWithRole('seller');

    $row = DB::table('model_has_roles')->where('model_id', $user->id)->first();

    expect($row->id)->not->toBeNull();
});

it('grants and syncs direct permissions through the custom pivot', function () {
    $user = User::factory()->create();

    $user->givePermissionTo('view_cost');

    expect($user->fresh()->can('view_cost'))->toBeTrue()
        ->and($user->permissions->first()->pivot)->toBeInstanceOf(ModelHasPermission::class);

    $user->syncPermissions(['view_margin']);

    expect($user->fresh()->can('view_cost'))->toBeFalse()
        ->and($user->fresh()->can('view_margin'))->toBeTrue();
});

it('keeps role to permission links on the custom pivot with ids', function () {
    $role = Role::query()->where('name', 'accountant')->firstOrFail();

    $pivotRow = DB::table('role_has_permissions')->where('role_id', $role->id)->first();

    expect($pivotRow->id)->not->toBeNull()
        ->and($role->permissions()->first()->pivot)->toBeInstanceOf(RoleHasPermission::class);
});

it('syncs role permissions and reads them back from the permission side', function () {
    $role = Role::factory()->create(['name' => 'auditor']);

    $role->syncPermissions(['view_cost', 'view_margin']);

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['view_cost', 'view_margin'])
        ->and(Permission::query()->where('name', 'view_cost')->first()->roles->pluck('name')->all())
        ->toContain('auditor');
});

it('unions the permissions of users with several roles', function () {
    $user = User::factory()->create();
    $user->assignRole(['seller', 'cashier']);

    expect($user->can('access_panel_admin'))->toBeTrue()
        ->and($user->can('access_panel_pos'))->toBeTrue()
        ->and($user->can('access_panel_driver'))->toBeFalse();
});
