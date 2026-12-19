<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only ledger. Rows are never updated or deleted (StockMovement throws); corrections are reversing movements.
 * deleted_at exists only to follow the schema convention and is never set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable()->unique();
            $table->uuid('batch_uuid')->nullable()->index();
            $table->string('type')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            // Added beside pallet_id so a pallet move, dissolve or reversal can name the pallet on each side.
            $table->foreignId('from_pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            $table->foreignId('to_pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            $table->decimal('qty', 18, 4)->nullable();
            $table->foreignId('uom_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->decimal('uom_qty', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->bigInteger('total_cost_cents')->nullable();
            $table->nullableMorphs('source');
            $table->foreignId('reason_code_id')->nullable()->constrained('reason_codes')->restrictOnDelete();
            // A movement can be reversed once: the unique index enforces it.
            $table->unsignedBigInteger('reverses_movement_id')->nullable()->unique();
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->softDeletes();

            $table->foreign('reverses_movement_id')->references('id')->on('stock_movements')->restrictOnDelete();
            $table->index(['product_id', 'occurred_at']);
            $table->index('lot_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
