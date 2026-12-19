<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns created before Phase 04 that point at warehouses and locations get their foreign keys now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('home_warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->foreign('default_warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreign('default_location_id')->references('id')->on('locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['default_location_id']);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropForeign(['default_warehouse_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['home_warehouse_id']);
        });
    }
};
