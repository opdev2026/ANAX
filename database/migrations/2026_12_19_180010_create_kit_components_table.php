<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kit_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('component_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('component_unit_id')->nullable()->constrained('product_units')->restrictOnDelete();
            $table->decimal('qty', 18, 4)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['kit_product_id', 'component_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kit_components');
    }
};
