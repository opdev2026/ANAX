<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\ReorderService;
use Illuminate\Database\Seeder;

/**
 * Demo purchase orders in different states and a reorder list, built through the services. Skips itself when there
 * are no active vendors, buyable products or warehouses, or when orders already exist.
 */
class PurchasingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (PurchaseOrder::query()->exists()) {
            return;
        }

        $vendors = Vendor::query()->active()->orderBy('id')->limit(2)->get();
        $products = Product::query()->active()->whereHas('units', fn ($units) => $units->where('can_buy', true))->with('units')->orderBy('id')->limit(4)->get();
        $warehouse = Warehouse::query()->where('is_active', true)->orderByDesc('is_default')->first();
        $manager = User::query()->whereHas('roles', fn ($roles) => $roles->where('name', 'manager'))->first()
            ?? User::query()->where('email', 'owner@example.test')->first();

        if ($vendors->isEmpty() || $products->isEmpty() || $warehouse === null || $manager === null) {
            return;
        }

        $orders = app(PurchaseOrderService::class);

        $lines = function (int $offset) use ($products): array {
            $selected = $products->values()->slice($offset)->take(2);

            if ($selected->isEmpty()) {
                $selected = $products->take(1);
            }

            return $selected->map(fn (Product $product): array => [
                'product_id' => $product->getKey(),
                'product_unit_id' => $product->units->firstWhere('can_buy', true)->getKey(),
                'uom_qty' => 2,
                'unit_cost_cents' => 1200,
            ])->values()->all();
        };

        $header = fn (Vendor $vendor): array => [
            'vendor_id' => $vendor->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'order_date' => now()->subDays(10)->toDateString(),
        ];

        // Draft, approved, sent, and partly received.
        $orders->create($manager, $header($vendors[0]), $lines(0));

        $approved = $orders->submit($manager, $orders->create($manager, $header($vendors[0]), $lines(0)));

        $sent = $orders->submit($manager, $orders->create($manager, $header($vendors[1 % $vendors->count()]), $lines(1)));
        $orders->send($manager, $sent);

        $partly = $orders->submit($manager, $orders->create($manager, $header($vendors[0]), $lines(0)));
        $orders->send($manager, $partly);
        $firstLine = $partly->refresh()->lines->first();
        $orders->recordReceipt($firstLine, (float) $firstLine->qty_base / 2);

        app(ReorderService::class)->generate();
    }
}
