<?php

namespace App\Services\Roles;

use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role administration. Permission changes are logged with before and after values.
 */
class RoleService
{
    /**
     * Clones a role's permissions and approval limits into a new, non-system role.
     */
    public function duplicateRole(Role $source, string $newName): Role
    {
        return DB::transaction(function () use ($source, $newName): Role {
            $source->load(['permissions', 'approvalLimits']);

            $copy = Role::query()->create([
                'name' => $newName,
                'guard_name' => $source->guard_name,
                'description' => $source->description,
                'alert_on_new_device' => $source->alert_on_new_device,
                'is_system' => false,
            ]);

            $copy->syncPermissions($source->permissions->pluck('name')->all());

            foreach ($source->approvalLimits as $limit) {
                RoleApprovalLimit::query()->create([
                    'role_id' => $copy->getKey(),
                    'rule_key' => $limit->rule_key,
                    'max_value_cents' => $limit->max_value_cents,
                    'max_percent' => $limit->max_percent,
                ]);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $copy;
        });
    }

    /**
     * Replaces a role's permissions and records the before and after names in the activity log.
     *
     * @param  list<string>  $permissionNames
     */
    public function syncPermissions(Role $role, array $permissionNames, ?User $actor = null): Role
    {
        return DB::transaction(function () use ($role, $permissionNames, $actor): Role {
            $before = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->syncPermissions($permissionNames);

            $after = $role->permissions()->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                activity('permissions')
                    ->performedOn($role)
                    ->causedBy($actor)
                    ->event('permissions_synced')
                    ->withProperties(['before' => $before, 'after' => $after])
                    ->log('Role permissions changed');
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role;
        });
    }
}
