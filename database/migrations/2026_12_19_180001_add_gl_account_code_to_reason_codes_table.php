<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13 will post journal lines to the chart of accounts. Until then a reason code may name its GL account by code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reason_codes', function (Blueprint $table) {
            $table->string('gl_account_code')->nullable()->after('gl_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('reason_codes', function (Blueprint $table) {
            $table->dropColumn('gl_account_code');
        });
    }
};
