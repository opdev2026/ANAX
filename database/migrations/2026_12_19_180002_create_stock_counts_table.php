<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->string('type')->nullable();
            $table->string('state')->nullable();
            $table->json('scope')->nullable();
            $table->boolean('is_blind')->nullable()->default(true);
            $table->boolean('freeze_movements')->nullable()->default(false);
            $table->date('scheduled_for')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('review_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('total_variance_value_cents')->nullable()->default(0);
            // Addition to the spec: the bins this count froze, so cancelling or posting releases only those.
            $table->json('frozen_location_ids')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['warehouse_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_counts');
    }
};
