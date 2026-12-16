<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->nullable()->unique();
            $table->string('name')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->longText('description')->nullable();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('tax_category_id')->nullable()->constrained('tax_categories')->restrictOnDelete();
            $table->string('type')->nullable()->default('regular');
            $table->string('status')->nullable()->default('draft');
            $table->boolean('is_lot_tracked')->nullable()->default(false);
            $table->boolean('is_expiry_tracked')->nullable()->default(false);
            $table->integer('min_shelf_life_days')->nullable();
            $table->boolean('has_variants')->nullable()->default(false);
            $table->boolean('is_sold_as_is')->nullable()->default(false);
            $table->boolean('is_returnable')->nullable()->default(true);
            $table->boolean('is_web_enabled')->nullable()->default(false);
            $table->boolean('is_kit')->nullable()->default(false);
            $table->bigInteger('standard_cost_cents')->nullable();
            $table->bigInteger('average_cost_cents')->nullable()->default(0);
            $table->bigInteger('last_cost_cents')->nullable();
            $table->bigInteger('min_price_cents')->nullable();
            $table->decimal('min_margin_percent', 7, 4)->nullable();
            $table->decimal('reorder_point_qty', 18, 4)->nullable();
            $table->decimal('max_stock_qty', 18, 4)->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable()->index();
            $table->text('storage_notes')->nullable();
            $table->decimal('weight_lb', 10, 4)->nullable();
            $table->decimal('length_in', 10, 2)->nullable();
            $table->decimal('width_in', 10, 2)->nullable();
            $table->decimal('height_in', 10, 2)->nullable();
            $table->string('vendor_part_number')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('country_of_origin')->nullable();
            $table->string('legacy_fishbowl_id')->nullable()->index();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('category_id');
            $table->index('brand_id');

            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['name', 'sku']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
