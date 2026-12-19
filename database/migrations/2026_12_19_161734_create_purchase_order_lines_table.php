<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->cascadeOnDelete();
            $table->unsignedInteger('line_no')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->string('vendor_part_number')->nullable();
            $table->decimal('uom_qty', 18, 4)->nullable()->default(0);
            $table->decimal('qty_base', 18, 4)->nullable()->default(0);
            $table->bigInteger('unit_cost_cents')->nullable()->default(0);
            $table->bigInteger('line_total_cents')->nullable()->default(0);
            $table->bigInteger('last_cost_cents')->nullable();
            $table->decimal('cost_increase_percent', 7, 4)->nullable();
            $table->decimal('qty_received_base', 18, 4)->nullable()->default(0);
            $table->decimal('qty_billed_base', 18, 4)->nullable()->default(0);
            $table->decimal('qty_cancelled_base', 18, 4)->nullable()->default(0);
            $table->date('expected_expires_on')->nullable();
            $table->string('condition')->nullable();
            $table->bigInteger('planned_price_cents')->nullable();
            $table->decimal('expected_margin_percent', 7, 4)->nullable();
            $table->integer('remaining_shelf_life_days')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['purchase_order_id', 'line_no']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
    }
};
