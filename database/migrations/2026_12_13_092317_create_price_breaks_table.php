<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_item_id')->nullable()->constrained('price_list_items')->cascadeOnDelete();
            $table->decimal('min_qty', 18, 4)->nullable();
            $table->bigInteger('price_cents')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_breaks');
    }
};
