<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closeout_review_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('closeout_review_id')->nullable()->constrained('closeout_reviews')->cascadeOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->decimal('qty_base', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->bigInteger('current_price_cents')->nullable();
            $table->integer('days_to_expiry')->nullable();
            $table->integer('days_without_sale')->nullable();
            $table->string('suggested_action')->nullable();
            $table->string('chosen_action')->nullable();
            $table->bigInteger('new_price_cents')->nullable();
            $table->json('target_customer_ids')->nullable();
            $table->nullableMorphs('result');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closeout_review_lines');
    }
};
