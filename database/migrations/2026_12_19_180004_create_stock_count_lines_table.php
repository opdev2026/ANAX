<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->nullable()->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            // Hidden from counters: only reviewers see it, and never in a page or Livewire state a counter receives.
            $table->decimal('expected_qty', 18, 4)->nullable()->default(0);
            $table->decimal('counted_qty', 18, 4)->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->decimal('recount_qty', 18, 4)->nullable();
            $table->foreignId('recounted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recounted_at')->nullable();
            // Addition to the spec: the person a line was sent to for recount.
            $table->foreignId('recount_assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('final_qty', 18, 4)->nullable();
            $table->decimal('variance_qty', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->bigInteger('variance_value_cents')->nullable();
            $table->foreignId('reason_code_id')->nullable()->constrained('reason_codes')->nullOnDelete();
            $table->string('status')->nullable()->default('pending');
            $table->boolean('is_unexpected')->nullable()->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['stock_count_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_lines');
    }
};
