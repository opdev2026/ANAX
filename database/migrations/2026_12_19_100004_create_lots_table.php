<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('lot_number')->nullable();
            $table->boolean('is_internal')->nullable()->default(false);
            $table->date('expires_on')->nullable();
            $table->date('manufactured_on')->nullable();
            $table->string('stage')->nullable()->default('available');
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->restrictOnDelete();
            // FK to receipt_lines is added in Phase 06 (lot origin).
            $table->unsignedBigInteger('receipt_line_id')->nullable();
            $table->bigInteger('unit_cost_cents')->nullable()->default(0);
            $table->bigInteger('closeout_price_cents')->nullable();
            $table->boolean('is_sold_as_is')->nullable()->default(false);
            $table->text('condition_notes')->nullable();
            $table->boolean('is_on_hold')->nullable()->default(false);
            $table->string('hold_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'product_variant_id', 'lot_number']);
            $table->index('expires_on');
            $table->index('stage');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};
