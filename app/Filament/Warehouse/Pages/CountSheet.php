<?php

namespace App\Filament\Warehouse\Pages;

use App\Enums\CountLineStatus;
use App\Enums\StockCountState;
use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\WarehouseAccessService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\StockCountService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Blind count sheet for counters. A counter scans a bin and types what they see. Expected quantities are never loaded
 * into this page: lines carry only what the counter needs and their status is shown as "Counted" or "To count".
 */
class CountSheet extends Page
{
    use ResolvesWarehouseScans;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Count sheet';

    protected static ?string $title = 'Count sheet';

    protected string $view = 'filament.warehouse.pages.count-sheet';

    public ?int $countId = null;

    public string $binCode = '';

    public ?int $binId = null;

    /** @var array<int, string> */
    public array $quantities = [];

    public string $newSku = '';

    public string $newLot = '';

    public string $newQty = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('record_stock_count') ?? false;
    }

    /**
     * @return Collection<int, StockCount>
     */
    #[Computed]
    public function openCounts(): Collection
    {
        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses(StockCount::query(), auth()->user())
            ->where('state', StockCountState::Counting->value)
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'number', 'warehouse_id']);
    }

    /**
     * What the counter sees for the scanned bin: product, lot, pallet and whether it is counted. Never the expected quantity.
     *
     * @return array<int, array{id: int, sku: string, lot: string, pallet: string, status: string}>
     */
    #[Computed]
    public function lines(): array
    {
        $count = $this->countId === null ? null : StockCount::query()->find($this->countId);
        $bin = $this->binId === null ? null : $this->visibleBins()->find($this->binId);

        if ($count === null || $bin === null) {
            return [];
        }

        return app(StockCountService::class)->binLines($count, $bin)
            ->map(fn (StockCountLine $line): array => [
                'id' => $line->getKey(),
                'sku' => (string) $line->product?->sku,
                'lot' => (string) ($line->lot?->lot_number ?? '—'),
                'pallet' => (string) ($line->pallet?->code ?? '—'),
                'status' => $this->statusFor($line),
            ])
            ->all();
    }

    public function scanBin(): void
    {
        $bin = $this->findBin($this->binCode);

        if ($bin === null) {
            $this->notify('Bin not found in your warehouses.', danger: true);

            return;
        }

        $this->binId = $bin->getKey();
        $this->quantities = [];
        unset($this->lines);
    }

    public function saveLine(int $lineId): void
    {
        $line = StockCountLine::query()->with(['product', 'lot', 'location', 'pallet'])->find($lineId);
        $quantity = $this->quantities[$lineId] ?? '';

        if ($line === null || ! is_numeric($quantity)) {
            $this->notify('Enter the quantity you counted.', danger: true);

            return;
        }

        $this->guard(function () use ($line, $quantity): void {
            $counts = app(StockCountService::class);
            $count = StockCount::query()->findOrFail($line->stock_count_id);

            if ($line->status === CountLineStatus::Recount) {
                $counts->recordRecount(auth()->user(), $line, (float) $quantity);
            } else {
                $counts->recordCount(auth()->user(), $count, $line->location, $line->product, $line->lot, $line->pallet, (float) $quantity);
            }
        }, 'Count saved');

        unset($this->quantities[$lineId], $this->lines);
    }

    /**
     * A product the counter finds in the bin that the count did not expect.
     */
    public function addFound(): void
    {
        $product = $this->findProduct($this->newSku);
        $lot = $product === null ? null : $this->findLot($product, $this->newLot);
        $bin = $this->findBin($this->binCode);
        $count = $this->countId === null ? null : StockCount::query()->find($this->countId);

        if ($product === null || $lot === null || $bin === null || $count === null || ! is_numeric($this->newQty)) {
            $this->notify('Check the product, lot, quantity and bin.', danger: true);

            return;
        }

        $this->guard(function () use ($count, $bin, $product, $lot): void {
            app(StockCountService::class)->recordCount(auth()->user(), $count, $bin, $product, $lot, null, (float) $this->newQty);
        }, 'Found item recorded');

        $this->newSku = $this->newLot = $this->newQty = '';
        unset($this->lines);
    }

    private function statusFor(StockCountLine $line): string
    {
        if ($line->status === CountLineStatus::Recount && (int) $line->counted_by !== (int) auth()->id()) {
            return 'To count';
        }

        return $line->counted_qty === null ? 'To count' : 'Counted';
    }

    private function guard(callable $call, string $success): void
    {
        try {
            $call();

            $this->notify($success);
        } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
            $this->notify($exception->getMessage(), danger: true);
        }
    }

    private function notify(string $title, bool $danger = false): void
    {
        $notification = Notification::make()->title($title);

        ($danger ? $notification->danger() : $notification->success())->send();
    }
}
