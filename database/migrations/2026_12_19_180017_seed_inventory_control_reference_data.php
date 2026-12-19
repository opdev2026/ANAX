<?php

use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\InventoryControlReferenceSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Databases created before Phase 07 lack its permissions, reason codes, document prefixes and manager approval limits.
 * Fresh installs get them from the seeders. Running this again changes nothing that already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new InventoryControlReferenceSeeder)->run(app(PermissionRegistry::class));
    }

    public function down(): void
    {
        //
    }
};
