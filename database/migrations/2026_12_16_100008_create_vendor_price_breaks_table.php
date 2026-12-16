<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_price_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_product_id')->nullable()->constrained('vendor_products')->cascadeOnDelete();
            $table->decimal('min_qty', 18, 4)->nullable();
            $table->bigInteger('cost_cents')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_price_breaks');
    }
};
