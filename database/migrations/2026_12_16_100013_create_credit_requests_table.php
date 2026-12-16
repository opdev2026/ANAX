<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->bigInteger('requested_limit_cents')->nullable();
            $table->foreignId('requested_payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->text('justification')->nullable();
            $table->json('trade_references')->nullable();
            $table->string('status')->nullable()->default('pending')->index();
            $table->bigInteger('approved_limit_cents')->nullable();
            $table->foreignId('approved_payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_requests');
    }
};
