<?php

use Database\Seeders\InventoryReferenceSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Databases created before Phase 04 have no warehouse, system locations or lot and pallet sequences. Fresh installs
 * get them from DatabaseSeeder; this adds them to existing databases. The seeder is idempotent, so existing
 * warehouses, locations and sequence counters are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new InventoryReferenceSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
