<?php

namespace App\Filament\Warehouse\Pages;

use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Services\Receiving\ReceivingException;
use App\Services\Receiving\ReceivingService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;

/**
 * Receiving at the dock: pick the order, scan the cartons, enter lots and expiry, record damage, confirm. Scanning is a
 * keyboard-wedge text input that submits on Enter. Costs are never shown here.
 */
class ReceivePurchaseOrder extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Receive';

    protected static ?string $title = 'Receive purchase order';

    protected string $view = 'filament.warehouse.pages.receive-purchase-order';

    public ?int $purchaseOrderId = null;

    public ?int $receiptId = null;

    public string $barcode = '';

    public float $scanQuantity = 1;

    public string $vendorPackingSlip = '';

    /** @var array<int, array{lot: string, expires: string, qty: string}> */
    public array $lotEntries = [];

    /** @var array<int, string> */
    public array $damageEntries = [];

    public mixed $damagePhoto = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_receipt') ?? false;
    }

    public function mount(): void
    {
        $this->purchaseOrderId = request()->integer('purchaseOrder') ?: null;
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    #[Computed]
    public function orders(): Collection
    {
        return app(ReceivingService::class)->receivableOrders();
    }

    #[Computed]
    public function receipt(): ?Receipt
    {
        if ($this->receiptId === null) {
            return null;
        }

        return Receipt::query()
            ->with(['purchaseOrder', 'lines.product', 'lines.unit', 'lines.lots'])
            ->find($this->receiptId);
    }

    public function startReceipt(int $purchaseOrderId): void
    {
        try {
            $receipt = app(ReceivingService::class)->startReceipt(
                auth()->user(),
                PurchaseOrder::query()->findOrFail($purchaseOrderId),
                ['vendor_packing_slip' => $this->vendorPackingSlip !== '' ? $this->vendorPackingSlip : null],
            );

            $this->receiptId = $receipt->getKey();
            $this->purchaseOrderId = $purchaseOrderId;
            unset($this->receipt);
        } catch (ReceivingException $exception) {
            $this->notifyDanger($exception->getMessage());
        }
    }

    public function scan(): void
    {
        $code = trim($this->barcode);

        if ($code === '' || $this->receiptId === null) {
            $this->notifyDanger('Start a receipt, then scan an item.');

            return;
        }

        try {
            app(ReceivingService::class)->scanItem(auth()->user(), $this->receipt, $code, (float) $this->scanQuantity);
            $this->barcode = '';
            $this->scanQuantity = 1;
            unset($this->receipt);
        } catch (ReceivingException $exception) {
            $this->notifyDanger($exception->getMessage());
        }
    }

    public function addLot(int $lineId): void
    {
        $entry = $this->lotEntries[$lineId] ?? ['lot' => '', 'expires' => '', 'qty' => ''];

        try {
            $line = ReceiptLine::query()->findOrFail($lineId);

            app(ReceivingService::class)->addLot(
                auth()->user(),
                $line,
                (float) $entry['qty'],
                trim($entry['lot']) !== '' ? trim($entry['lot']) : null,
                $entry['expires'] !== '' ? CarbonImmutable::parse($entry['expires']) : null,
            );

            $this->lotEntries[$lineId] = ['lot' => '', 'expires' => '', 'qty' => ''];
            unset($this->receipt);
        } catch (ReceivingException $exception) {
            $this->notifyDanger($exception->getMessage());
        }
    }

    public function recordDamage(int $lineId): void
    {
        try {
            app(ReceivingService::class)->recordDamage(
                auth()->user(),
                ReceiptLine::query()->findOrFail($lineId),
                (float) ($this->damageEntries[$lineId] ?? 0),
            );
            unset($this->receipt);
        } catch (ReceivingException $exception) {
            $this->notifyDanger($exception->getMessage());
        }
    }

    public function attachDamagePhoto(): void
    {
        $this->validate(['damagePhoto' => ['required', 'image', 'max:10240']]);

        if ($this->receiptId === null) {
            $this->notifyDanger('Start a receipt first.');

            return;
        }

        app(ReceivingService::class)->attachFile(auth()->user(), $this->receipt, 'damage_photos', $this->damagePhoto);
        $this->damagePhoto = null;

        Notification::make()->title('Photo attached')->success()->send();
    }

    public function confirmReceipt(): void
    {
        if ($this->receiptId === null) {
            return;
        }

        try {
            app(ReceivingService::class)->confirm(auth()->user(), $this->receipt);

            Notification::make()->title('Receipt confirmed. Put-away tasks and labels are ready.')->success()->send();
            unset($this->receipt);
        } catch (ReceivingException $exception) {
            $this->notifyDanger($exception->getMessage());
        }
    }

    private function notifyDanger(string $message): void
    {
        Notification::make()->title($message)->danger()->send();
    }
}
