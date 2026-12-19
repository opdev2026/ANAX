<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_line_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_line_id')->nullable()->constrained('receipt_lines')->cascadeOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->string('lot_number')->nullable();
            $table->date('expires_on')->nullable();
            $table->decimal('qty_base', 18, 4)->nullable()->default(0);
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->nullOnDelete();
            $table->integer('shelf_life_days')->nullable();
            $table->boolean('is_below_min_shelf_life')->nullable()->default(false);
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('lot_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_line_lots');
    }
};
