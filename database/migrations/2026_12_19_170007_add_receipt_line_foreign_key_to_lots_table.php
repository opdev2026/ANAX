<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 04 left lots.receipt_line_id as a plain column; Phase 06 adds the constraint now that receipt_lines exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lots', function (Blueprint $table) {
            $table->foreign('receipt_line_id')->references('id')->on('receipt_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lots', function (Blueprint $table) {
            $table->dropForeign(['receipt_line_id']);
        });
    }
};
