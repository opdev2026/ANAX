<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->unsignedInteger('revision')->nullable()->default(0);
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->string('type')->nullable()->default('regular');
            $table->string('state')->nullable()->default('draft');
            $table->date('order_date')->nullable();
            $table->date('expected_date')->nullable();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->string('vendor_reference')->nullable();
            $table->string('ship_via')->nullable();
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->bigInteger('subtotal_cents')->nullable()->default(0);
            $table->bigInteger('charges_cents')->nullable()->default(0);
            $table->bigInteger('total_cents')->nullable()->default(0);
            $table->bigInteger('deposit_cents')->nullable()->default(0);
            $table->bigInteger('received_value_cents')->nullable()->default(0);
            $table->bigInteger('billed_value_cents')->nullable()->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->json('sent_to')->nullable();
            $table->timestamp('fully_received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('closed_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['state', 'expected_date']);
            $table->index(['vendor_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
