<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_approval_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('rule_key')->nullable();
            $table->bigInteger('max_value_cents')->nullable();
            $table->decimal('max_percent', 7, 4)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'rule_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_approval_limits');
    }
};
