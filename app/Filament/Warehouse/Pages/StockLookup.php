<?php

namespace App\Filament\Warehouse\Pages;

use App\Models\Product;
use App\Models\StockBalance;
use App\Services\Inventory\WarehouseAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Where does a product sit right now: its balances by location, lot and status. Shows quantities only, never cost.
 */
class StockLookup extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock lookup';

    protected static ?string $title = 'Stock lookup';

    protected string $view = 'filament.warehouse.pages.stock-lookup';

    public ?int $productId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_stock_on_hand') ?? false;
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()->orderBy('sku')->limit(500)->get(['id', 'sku', 'name']);
    }

    /**
     * @return Collection<int, StockBalance>
     */
    #[Computed]
    public function balances(): Collection
    {
        if ($this->productId === null) {
            return new Collection;
        }

        $query = StockBalance::query()
            ->where('product_id', $this->productId)
            ->with(['lot', 'location', 'pallet'])
            ->orderBy('location_id');

        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses($query, auth()->user())
            ->get();
    }
}
