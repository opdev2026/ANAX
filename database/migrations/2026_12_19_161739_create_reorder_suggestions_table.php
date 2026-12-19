<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->restrictOnDelete();
            $table->decimal('qty_available', 18, 4)->nullable()->default(0);
            $table->decimal('qty_on_order', 18, 4)->nullable()->default(0);
            $table->decimal('qty_backordered', 18, 4)->nullable()->default(0);
            $table->decimal('reorder_point', 18, 4)->nullable()->default(0);
            $table->decimal('avg_daily_sales', 18, 4)->nullable()->default(0);
            $table->decimal('suggested_qty_base', 18, 4)->nullable()->default(0);
            $table->foreignId('suggested_unit_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->decimal('suggested_uom_qty', 18, 4)->nullable()->default(0);
            $table->string('status')->nullable()->default('open');
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->date('generated_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'product_variant_id', 'warehouse_id', 'generated_on'], 'reorder_suggestions_unique_per_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorder_suggestions');
    }
};
