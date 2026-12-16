<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('account_number')->nullable()->unique();
            $table->string('type')->nullable();
            $table->string('status')->nullable()->index();
            $table->string('business_name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('display_name')->nullable()->index();
            $table->string('phone')->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->foreignId('price_list_id')->nullable()->constrained('price_lists')->restrictOnDelete();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->bigInteger('credit_limit_cents')->nullable()->default(0);
            $table->string('credit_status')->nullable()->default('ok');
            $table->bigInteger('balance_cents')->nullable()->default(0);
            $table->bigInteger('overdue_cents')->nullable()->default(0);
            $table->foreignId('assigned_seller_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_tax_exempt')->nullable()->default(false);
            $table->integer('min_shelf_life_days')->nullable();
            $table->boolean('first_order_discount_used')->nullable()->default(false);
            $table->text('hold_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('source')->nullable();
            // FK to the receivables account is added in Phase 13.
            $table->unsignedBigInteger('ar_account_id')->nullable();
            $table->string('legacy_fishbowl_id')->nullable()->index();
            $table->string('legacy_qbo_id')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
