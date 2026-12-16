<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->unique();
            $table->string('legal_name')->nullable();
            $table->string('dba_name')->nullable();
            $table->string('type')->nullable();
            $table->string('status')->nullable()->default('active')->index();
            $table->text('hold_reason')->nullable();
            $table->text('tax_id')->nullable();
            $table->boolean('is_1099_eligible')->nullable()->default(false);
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->integer('lead_time_days')->nullable()->default(0);
            $table->bigInteger('minimum_order_cents')->nullable();
            // FK to warehouses is added in Phase 04.
            $table->unsignedBigInteger('default_warehouse_id')->nullable()->index();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('website')->nullable();
            $table->json('remit_to_address')->nullable();
            $table->text('notes')->nullable();
            // FK to the chart of accounts is added in Phase 13.
            $table->unsignedBigInteger('ap_account_id')->nullable();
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
        Schema::dropIfExists('vendors');
    }
};
