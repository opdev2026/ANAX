<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nrv_writedowns', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->decimal('qty_base', 18, 4)->nullable();
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->bigInteger('nrv_per_unit_cents')->nullable();
            $table->bigInteger('writedown_cents')->nullable();
            $table->string('state')->nullable();
            $table->timestamp('proposed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->bigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['lot_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nrv_writedowns');
    }
};
