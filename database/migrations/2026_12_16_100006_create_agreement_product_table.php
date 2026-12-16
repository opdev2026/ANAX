<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distribution_agreement_id')->nullable()->constrained('distribution_agreements')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['distribution_agreement_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_product');
    }
};
