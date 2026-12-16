<?php

use Database\Seeders\DocumentSequenceSeeder;
use Database\Seeders\PaymentTermSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Customers, vendors and agreements need the standard payment terms and their document sequences (CUS, VEN, AGR).
 * Fresh installs get them from the seeders; this adds them to databases created before Phase 03. Both seeders are
 * idempotent, so existing terms and sequence counters are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PaymentTermSeeder)->run();
        (new DocumentSequenceSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
