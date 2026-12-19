<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->nullable()->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained('purchase_order_lines')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->decimal('uom_qty', 18, 4)->nullable()->default(0);
            $table->decimal('qty_base', 18, 4)->nullable()->default(0);
            $table->decimal('qty_damaged_base', 18, 4)->nullable()->default(0);
            $table->bigInteger('unit_cost_cents')->nullable()->default(0);
            $table->boolean('is_unplanned')->nullable()->default(false);
            $table->decimal('over_receipt_base', 18, 4)->nullable()->default(0);
            $table->string('outcome')->nullable()->default('accepted');
            $table->string('discrepancy_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['receipt_id', 'purchase_order_line_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_lines');
    }
};
