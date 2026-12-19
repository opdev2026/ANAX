<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kit_builds', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('type')->nullable();
            $table->foreignId('kit_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->decimal('qty', 18, 4)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('kit_lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            // Addition to the spec: a break points back at the build it takes apart.
            $table->foreignId('original_kit_build_id')->nullable()->constrained('kit_builds')->restrictOnDelete();
            $table->string('state')->nullable();
            $table->bigInteger('total_cost_cents')->nullable()->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kit_builds');
    }
};
