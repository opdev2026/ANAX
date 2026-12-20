<?php

use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\ExpiryCloseoutReferenceSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Databases created before Phase 08 lack its permissions, the NRV approval rule and its accountant limit, document
 * prefixes and default markdown rules. Fresh installs get them from the seeders. Running this again changes nothing that
 * already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ExpiryCloseoutReferenceSeeder)->run(app(PermissionRegistry::class));
    }

    public function down(): void
    {
        //
    }
};
