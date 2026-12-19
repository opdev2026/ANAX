<?php

namespace App\Filament\Warehouse\Pages;

use App\Models\LabelPrintJob;
use App\Models\Location;
use App\Models\Pallet;
use App\Models\ProductBarcode;
use App\Services\Labels\LabelPrintService;
use App\Services\Receiving\ReceivingException;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;

/**
 * Queue a label by scanning a product barcode, a bin or a pallet, then open and mark the queued jobs printed.
 */
class PrintLabels extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Print labels';

    protected static ?string $title = 'Print labels';

    protected string $view = 'filament.warehouse.pages.print-labels';

    public string $scanCode = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('print_labels') ?? false;
    }

    /**
     * @return Collection<int, LabelPrintJob>
     */
    #[Computed]
    public function jobs(): Collection
    {
        return LabelPrintJob::query()->with('requester')->limit(50)->get();
    }

    public function queueByScan(): void
    {
        $code = trim($this->scanCode);

        if ($code === '') {
            return;
        }

        $record = $this->resolve($code);

        if ($record === null) {
            Notification::make()->title("Nothing matches {$code}.")->danger()->send();

            return;
        }

        try {
            app(LabelPrintService::class)->queueFor(auth()->user(), $record);

            $this->scanCode = '';
            unset($this->jobs);
            Notification::make()->title('Label queued')->success()->send();
        } catch (ReceivingException|\InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    public function markPrinted(int $jobId): void
    {
        app(LabelPrintService::class)->markPrinted(auth()->user(), LabelPrintJob::query()->findOrFail($jobId));
        unset($this->jobs);
    }

    private function resolve(string $code): ?Model
    {
        return ProductBarcode::query()->where('barcode', $code)->first()
            ?? Location::query()->where('barcode', $code)->orWhere('code', $code)->first()
            ?? Pallet::query()->where('code', $code)->first();
    }
}
