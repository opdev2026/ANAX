<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read model per product x variant x warehouse, rebuilt from stock_balances by RefreshStockSummary.
 * Unique key instead of a composite primary key because product_variant_id is nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stock_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->decimal('qty_on_hand', 18, 4)->nullable()->default(0);
            $table->decimal('qty_reserved', 18, 4)->nullable()->default(0);
            $table->decimal('qty_available', 18, 4)->nullable()->default(0);
            $table->decimal('qty_on_order', 18, 4)->nullable()->default(0);
            $table->decimal('qty_in_transit', 18, 4)->nullable()->default(0);
            $table->decimal('qty_quarantine', 18, 4)->nullable()->default(0);
            $table->decimal('qty_damaged', 18, 4)->nullable()->default(0);
            $table->decimal('qty_expired', 18, 4)->nullable()->default(0);
            $table->decimal('qty_backordered', 18, 4)->nullable()->default(0);
            $table->bigInteger('value_cents')->nullable()->default(0);
            $table->timestamp('last_movement_at')->nullable();
            $table->timestamp('last_sale_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'product_variant_id', 'warehouse_id'], 'product_stock_summaries_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_summaries');
    }
};
