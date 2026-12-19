<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\ApprovalRulesSeeder;
use Database\Seeders\DocumentSequenceSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * Databases created before Phase 05 lack the purchasing permissions, the purchase order approval rule and the
 * vendor deposit sequence. Fresh installs get them from the seeders. This adds whatever is missing, is safe to run
 * again, and only grants permissions: a role an owner has already customised keeps every permission it has.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ApprovalRulesSeeder)->run();
        (new DocumentSequenceSeeder)->run();

        $registry = app(PermissionRegistry::class);

        foreach ($registry->allPermissions() as $permissionName) {
            Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        foreach ($registry->matrix() as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                continue;
            }

            $granted = $role->permissions()->pluck('name')->all();
            $missing = array_values(array_diff($permissionNames, $granted));

            if ($missing !== []) {
                $role->givePermissionTo($missing);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        //
    }
};
