<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained('zones')->restrictOnDelete();
            $table->string('code')->nullable();
            $table->string('barcode')->nullable()->unique();
            $table->string('type')->nullable();
            $table->string('aisle')->nullable();
            $table->string('rack')->nullable();
            $table->string('level')->nullable();
            $table->string('bin')->nullable();
            $table->integer('pick_sequence')->nullable()->default(0);
            $table->boolean('is_pick_face')->nullable()->default(false);
            $table->foreignId('fixed_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->decimal('min_qty', 18, 4)->nullable();
            $table->decimal('max_qty', 18, 4)->nullable();
            $table->integer('capacity_pallets')->nullable();
            $table->decimal('capacity_cuft', 10, 2)->nullable();
            $table->decimal('max_weight_lb', 10, 2)->nullable();
            $table->string('allowed_status')->nullable()->default('available');
            $table->boolean('is_system')->nullable()->default(false);
            $table->boolean('is_frozen')->nullable()->default(false);
            $table->boolean('is_active')->nullable()->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['warehouse_id', 'code']);
            $table->index(['warehouse_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
