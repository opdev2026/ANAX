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
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('approvable');
            $table->string('rule_key')->nullable();
            $table->string('status')->nullable()->default('pending');
            $table->string('channel')->nullable()->default('notification');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('requested_value_cents')->nullable();
            $table->decimal('requested_percent', 7, 4)->nullable();
            $table->json('context')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->dateTime('escalated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['approvable_type', 'approvable_id', 'status']);
            $table->index(['rule_key', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
