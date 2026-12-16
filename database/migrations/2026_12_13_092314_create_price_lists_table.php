<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            // FK to customers is added in Phase 03; plain indexed column until then.
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->foreignId('parent_price_list_id')->nullable()->constrained('price_lists')->restrictOnDelete();
            $table->boolean('is_tax_inclusive')->nullable()->default(false);
            $table->boolean('is_active')->nullable()->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_lists');
    }
};
