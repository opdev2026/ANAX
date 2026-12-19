<?php

namespace App\Filament\Warehouse\Concerns;

use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Services\Inventory\WarehouseAccessService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Looks up what a worker scans (bin, product, lot), limited to the warehouses the signed-in user may see.
 */
trait ResolvesWarehouseScans
{
    /**
     * @return Builder<Location>
     */
    protected function visibleBins(): Builder
    {
        return app(WarehouseAccessService::class)->scopeToVisibleWarehouses(
            Location::query()->where('is_active', true),
            auth()->user(),
        );
    }

    protected function findBin(string $code): ?Location
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        return $this->visibleBins()->where('code', $code)->first();
    }

    protected function findProduct(string $sku): ?Product
    {
        $sku = trim($sku);

        return $sku === '' ? null : Product::query()->where('sku', $sku)->first();
    }

    protected function findLot(Product $product, string $lotNumber): ?Lot
    {
        $lotNumber = trim($lotNumber);

        if ($lotNumber === '') {
            return null;
        }

        return Lot::query()->where('product_id', $product->getKey())->where('lot_number', $lotNumber)->first();
    }
}
