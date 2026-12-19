<?php

namespace App\Filament\Warehouse\Pages;

use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\ReasonCode;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\AdjustmentService;
use App\Services\InventoryControl\InventoryControlException;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportFileUploads\WithFileUploads;

/**
 * One-line stock adjustment from the floor: scan the bin, the product and lot, type the change and the reason. It goes to
 * approval; stock moves only once a manager approves it.
 */
class QuickAdjustment extends Page
{
    use ResolvesWarehouseScans;
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Quick adjustment';

    protected static ?string $title = 'Quick adjustment';

    protected string $view = 'filament.warehouse.pages.quick-adjustment';

    public string $binCode = '';

    public string $sku = '';

    public string $lotNumber = '';

    public string $change = '';

    public ?string $reasonCodeId = null;

    public string $note = '';

    public $photo = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_stock_adjustment') ?? false;
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function reasons(): array
    {
        return ReasonCode::query()->where('type', 'adjustment')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function submit(): void
    {
        $bin = $this->findBin($this->binCode);
        $product = $this->findProduct($this->sku);
        $lot = $product === null ? null : $this->findLot($product, $this->lotNumber);
        $reason = $this->reasonCodeId === null ? null : ReasonCode::query()->find($this->reasonCodeId);

        if ($bin === null || $lot === null || $reason === null || ! is_numeric($this->change)) {
            Notification::make()->title('Check the bin, product, lot, change and reason.')->danger()->send();

            return;
        }

        try {
            app(AdjustmentService::class)->quickAdjustment(
                auth()->user(),
                Warehouse::query()->findOrFail($bin->warehouse_id),
                $lot,
                $bin,
                (float) $this->change,
                $reason,
                $this->note !== '' ? $this->note : null,
                null,
                $this->photo,
            );

            $this->reset(['binCode', 'sku', 'lotNumber', 'change', 'note', 'photo']);

            Notification::make()->title('Sent for approval')->success()->send();
        } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
