<?php

namespace App\Filament\Warehouse\Pages;

use App\Enums\TransferState;
use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\Transfer;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\WarehouseAccessService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\TransferService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Ships transfers out of the warehouse and receives transfers in by scanning the bin each line goes to. A shortfall is
 * recorded and flagged to the manager.
 */
class TransferDesk extends Page
{
    use ResolvesWarehouseScans;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Transfers';

    protected static ?string $title = 'Transfers';

    protected string $view = 'filament.warehouse.pages.transfer-desk';

    /** @var array<int, string> */
    public array $binCodes = [];

    /** @var array<int, string> */
    public array $receivedQty = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('ship_transfer') || $user?->can('receive_transfer'));
    }

    /**
     * Drafts leaving one of the visible warehouses.
     *
     * @return Collection<int, Transfer>
     */
    #[Computed]
    public function toShip(): Collection
    {
        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses(Transfer::query()->with(['fromWarehouse', 'lines.product', 'lines.lot'])->where('state', TransferState::Draft->value), auth()->user(), 'from_warehouse_id')
            ->orderBy('id')
            ->limit(100)
            ->get();
    }

    /**
     * Shipped transfers arriving at one of the visible warehouses.
     *
     * @return Collection<int, Transfer>
     */
    #[Computed]
    public function toReceive(): Collection
    {
        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses(Transfer::query()->with(['toWarehouse', 'lines.product', 'lines.lot', 'lines.fromLocation'])->where('state', TransferState::InTransit->value), auth()->user(), 'to_warehouse_id')
            ->orderBy('id')
            ->limit(100)
            ->get();
    }

    public function ship(int $transferId): void
    {
        $this->guard(fn () => app(TransferService::class)->ship(auth()->user(), Transfer::query()->findOrFail($transferId)), 'Transfer shipped');
        unset($this->toShip, $this->toReceive);
    }

    public function receive(int $transferId): void
    {
        $transfer = Transfer::query()->with('lines')->findOrFail($transferId);
        $receipts = [];

        foreach ($transfer->lines as $line) {
            $bin = $this->findBin((string) ($this->binCodes[$line->getKey()] ?? ''));
            $quantity = $this->receivedQty[$line->getKey()] ?? (string) $line->qty_sent;

            if ($bin === null || ! is_numeric($quantity)) {
                Notification::make()->title('Scan the bin and enter the quantity received for every line.')->danger()->send();

                return;
            }

            $receipts[$line->getKey()] = ['qty' => (float) $quantity, 'to_location_id' => $bin->getKey()];
        }

        $this->guard(fn () => app(TransferService::class)->receive(auth()->user(), $transfer, $receipts), 'Transfer received');
        $this->binCodes = [];
        $this->receivedQty = [];
        unset($this->toShip, $this->toReceive);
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
