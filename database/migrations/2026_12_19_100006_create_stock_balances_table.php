<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('pallet_id')->nullable()->constrained('pallets')->restrictOnDelete();
            $table->string('status')->nullable()->default('available');
            $table->decimal('qty_on_hand', 18, 4)->nullable()->default(0);
            $table->decimal('qty_reserved', 18, 4)->nullable()->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'product_variant_id', 'lot_id', 'location_id', 'status', 'pallet_id'], 'stock_balances_position_unique');
            $table->index(['product_id', 'warehouse_id', 'status']);
        });

        // Ledger integrity below the application: no negative stock and no reservation above on hand. SQLite cannot
        // add CHECK constraints to an existing table, so those drivers rely on InventoryService alone.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_qty_on_hand_check CHECK (qty_on_hand >= 0)');
            DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_qty_reserved_check CHECK (qty_reserved >= 0 AND qty_reserved <= qty_on_hand)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
