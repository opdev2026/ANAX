<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->restrictOnDelete();
            $table->decimal('factor', 18, 4)->nullable();
            $table->boolean('can_buy')->nullable()->default(false);
            $table->boolean('can_sell')->nullable()->default(true);
            $table->boolean('can_sell_retail')->nullable()->default(false);
            $table->boolean('is_default_purchase')->nullable()->default(false);
            $table->boolean('is_default_sale')->nullable()->default(false);
            $table->decimal('weight_lb', 10, 4)->nullable();
            $table->decimal('length_in', 10, 2)->nullable();
            $table->decimal('width_in', 10, 2)->nullable();
            $table->decimal('height_in', 10, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'unit_of_measure_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
