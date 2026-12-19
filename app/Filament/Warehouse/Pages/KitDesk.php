<?php

namespace App\Filament\Warehouse\Pages;

use App\Enums\KitBuildState;
use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\KitBuild;
use App\Models\Location;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\WarehouseAccessService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\KitService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Builds kits from their components (FEFO) and breaks posted builds back apart. Previews show the picks before anything moves.
 */
class KitDesk extends Page
{
    use ResolvesWarehouseScans;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCubeTransparent;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Kits';

    protected static ?string $title = 'Kits';

    protected string $view = 'filament.warehouse.pages.kit-desk';

    public string $kitSku = '';

    public string $binCode = '';

    public string $quantity = '';

    public ?int $buildId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('build_kit') || $user?->can('break_kit'));
    }

    /**
     * Components and the picks a build would take, lot by lot. Nothing moves.
     *
     * @return array<int, array{component: string, needed: float, short: float, picks: array<int, array{lot: string, bin: string, qty: float, expires: ?string}>}>
     */
    #[Computed]
    public function preview(): array
    {
        $product = $this->findProduct($this->kitSku);
        $bin = $this->findBin($this->binCode);

        if ($product === null || $bin === null || ! is_numeric($this->quantity) || (float) $this->quantity <= 0 || ! $product->is_kit) {
            return [];
        }

        $warehouse = Warehouse::query()->findOrFail($bin->warehouse_id);

        return collect(app(KitService::class)->preview($product, $warehouse, (float) $this->quantity))
            ->map(fn (array $row): array => [
                'component' => (string) $row['component']->sku,
                'needed' => (float) $row['qty_base'],
                'short' => (float) $row['short_base'],
                'picks' => collect($row['picks'])->map(fn (array $pick): array => [
                    'lot' => (string) $pick['lot_number'],
                    'bin' => (string) (Location::query()->find($pick['location_id'])?->code),
                    'qty' => (float) $pick['qty_base'],
                    'expires' => $pick['expires_on'] === null ? null : (string) $pick['expires_on'],
                ])->all(),
            ])
            ->all();
    }

    /**
     * Posted builds in the visible warehouses, the ones that can be broken.
     *
     * @return Collection<int, KitBuild>
     */
    #[Computed]
    public function postedBuilds(): Collection
    {
        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses(KitBuild::query()->with('kitProduct')->where('state', KitBuildState::Posted->value)->where('type', 'build'), auth()->user())
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function build(): void
    {
        $product = $this->findProduct($this->kitSku);
        $bin = $this->findBin($this->binCode);

        if ($product === null || $bin === null || ! is_numeric($this->quantity)) {
            Notification::make()->title('Check the kit, bin and quantity.')->danger()->send();

            return;
        }

        $this->guard(fn () => app(KitService::class)->build(auth()->user(), $product, (float) $this->quantity, $bin), 'Kit built');
    }

    public function breakKit(): void
    {
        $bin = $this->findBin($this->binCode);
        $build = $this->buildId === null ? null : KitBuild::query()->find($this->buildId);

        if ($bin === null || $build === null || ! is_numeric($this->quantity)) {
            Notification::make()->title('Choose the build, the bin and the quantity to break.')->danger()->send();

            return;
        }

        $this->guard(fn () => app(KitService::class)->breakKit(auth()->user(), $build, (float) $this->quantity, $bin), 'Kit broken into components');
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
