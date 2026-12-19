<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landed_cost_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->nullable()->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('receipt_line_id')->nullable()->constrained('receipt_lines')->cascadeOnDelete();
            $table->foreignId('purchase_order_charge_id')->nullable()->constrained('purchase_order_charges')->nullOnDelete();
            $table->unsignedBigInteger('vendor_bill_line_id')->nullable();
            $table->string('type')->nullable();
            $table->string('basis')->nullable();
            $table->bigInteger('amount_cents')->nullable()->default(0);
            $table->bigInteger('per_base_unit_cents')->nullable()->default(0);
            $table->boolean('is_superseded')->nullable()->default(false);
            $table->bigInteger('cogs_adjustment_cents')->nullable()->default(0);
            $table->bigInteger('inventory_adjustment_cents')->nullable()->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['receipt_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landed_cost_allocations');
    }
};
