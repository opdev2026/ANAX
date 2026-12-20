<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recall_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recall_id')->nullable()->constrained('recalls')->cascadeOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['recall_id', 'lot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_lots');
    }
};
