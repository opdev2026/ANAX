<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closeout_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->date('week_starting')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('state')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['week_starting', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closeout_reviews');
    }
};
