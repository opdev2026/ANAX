<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kit_build_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_build_id')->nullable()->constrained('kit_builds')->cascadeOnDelete();
            $table->foreignId('component_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->decimal('qty_base', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kit_build_lines');
    }
};
