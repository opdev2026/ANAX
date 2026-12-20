<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lot_markdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('markdown_rule_id')->nullable()->constrained('markdown_rules')->nullOnDelete();
            $table->foreignId('closeout_review_line_id')->nullable()->constrained('closeout_review_lines')->nullOnDelete();
            $table->bigInteger('previous_price_cents')->nullable();
            $table->bigInteger('new_price_cents')->nullable();
            $table->decimal('discount_percent', 7, 4)->nullable();
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['lot_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lot_markdowns');
    }
};
