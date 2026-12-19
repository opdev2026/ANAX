<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->nullable()->constrained('stock_adjustments')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            // Addition to the spec: the pallet the stock sits on, so the adjustment names the right balance.
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            $table->decimal('qty_delta', 18, 4)->nullable();
            $table->foreignId('uom_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->decimal('uom_qty', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->bigInteger('value_cents')->nullable();
            $table->foreignId('reason_code_id')->nullable()->constrained('reason_codes')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_lines');
    }
};
