<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('putaway_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_line_lot_id')->nullable()->constrained('receipt_line_lots')->nullOnDelete();
            $table->nullableMorphs('source');
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->nullOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('suggested_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('confirmed_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->decimal('qty_base', 18, 4)->nullable()->default(0);
            $table->string('status')->nullable()->default('pending');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'from_location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('putaway_tasks');
    }
};
