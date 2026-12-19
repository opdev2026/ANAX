<?php

namespace App\Filament\Warehouse\Pages;

use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\ProductUnit;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\UnitConversionService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Breaks a carton or pallet into pieces, or repacks loose pieces into a carton. Base quantities and cost do not change.
 */
class UnitBreakDesk extends Page
{
    use ResolvesWarehouseScans;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Break and repack';

    protected static ?string $title = 'Break and repack';

    protected string $view = 'filament.warehouse.pages.unit-break-desk';

    public string $sku = '';

    public string $lotNumber = '';

    public string $binCode = '';

    public string $palletCode = '';

    public ?int $fromUnitId = null;

    public ?int $toUnitId = null;

    public string $quantity = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('break_unit') || $user?->can('repack_unit'));
    }

    /**
     * @return Collection<int, ProductUnit>
     */
    #[Computed]
    public function units(): Collection
    {
        $product = $this->findProduct($this->sku);

        return $product === null
            ? collect()
            : ProductUnit::query()->with('unitOfMeasure')->where('product_id', $product->getKey())->orderBy('factor')->get();
    }

    public function breakUnit(): void
    {
        $context = $this->context();

        if ($context === null || $this->fromUnitId === null || $this->toUnitId === null || ! is_numeric($this->quantity)) {
            Notification::make()->title('Check the product, lot, bin, units and quantity.')->danger()->send();

            return;
        }

        $this->guard(function () use ($context): void {
            app(UnitConversionService::class)->breakUnit(
                auth()->user(),
                $context['lot'],
                $context['bin'],
                ProductUnit::query()->findOrFail($this->fromUnitId),
                (float) $this->quantity,
                ProductUnit::query()->findOrFail($this->toUnitId),
                $context['pallet'],
            );
        }, 'Unit broken');
    }

    public function repack(): void
    {
        $context = $this->context();

        if ($context === null || $this->toUnitId === null || ! is_numeric($this->quantity)) {
            Notification::make()->title('Check the product, lot, bin, unit and quantity.')->danger()->send();

            return;
        }

        $this->guard(function () use ($context): void {
            app(UnitConversionService::class)->repack(
                auth()->user(),
                $context['lot'],
                $context['bin'],
                ProductUnit::query()->findOrFail($this->toUnitId),
                (float) $this->quantity,
                $context['pallet'],
            );
        }, 'Repacked into a new pallet');
    }

    /**
     * @return array{lot: Lot, bin: Location, pallet: ?Pallet}|null
     */
    private function context(): ?array
    {
        $product = $this->findProduct($this->sku);
        $lot = $product === null ? null : $this->findLot($product, $this->lotNumber);
        $bin = $this->findBin($this->binCode);

        if ($lot === null || $bin === null) {
            return null;
        }

        $pallet = $this->palletCode === '' ? null : Pallet::query()->where('code', trim($this->palletCode))->where('warehouse_id', $bin->warehouse_id)->first();

        return ['lot' => $lot, 'bin' => $bin, 'pallet' => $pallet];
    }

    private function guard(callable $call, string $success): void
    {
        try {
            $call();

            Notification::make()->title($success)->success()->send();
        } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
