<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * sales_order_id, invoice_id and customer_return_id are plain ids: their tables arrive in Phases 09, 11 and 12, which add
 * the foreign keys then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recall_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recall_id')->nullable()->constrained('recalls')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->bigInteger('sales_order_id')->nullable();
            $table->bigInteger('invoice_id')->nullable();
            $table->string('document_label')->nullable();
            $table->decimal('qty_base', 18, 4)->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->bigInteger('customer_return_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['recall_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_customers');
    }
};
