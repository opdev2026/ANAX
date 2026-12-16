<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Creates every registry permission, the seeded system roles and their default matrix. Safe to re-run.
     */
    public function run(PermissionRegistry $registry): void
    {
        foreach ($registry->allPermissions() as $permissionName) {
            Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        foreach ($registry->roles() as $roleName => $definition) {
            $role = Role::query()->firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
            );

            $role->forceFill([
                'description' => $definition['label'].'. '.$definition['description'],
                'alert_on_new_device' => $definition['alert_on_new_device'],
                'is_system' => true,
            ])->save();

            $role->syncPermissions($registry->matrix()[$roleName] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
