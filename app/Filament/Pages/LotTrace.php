<?php

namespace App\Filament\Pages;

use App\Models\Lot;
use App\Services\Trace\LotTraceService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Lot trace: backward to receipts, purchase orders, vendors and kit components; forward to every customer and document
 * that received the lot, plus the kit builds and disposals that used it. Read-only.
 */
class LotTrace extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'Expiry & closeout';

    protected static ?string $navigationLabel = 'Lot trace';

    protected static ?string $title = 'Lot trace';

    protected string $view = 'filament.pages.lot-trace';

    #[Url(as: 'lot')]
    public ?int $lotId = null;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('view_lot_trace') ?? false;
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    public function getLotOptionsProperty(): array
    {
        return Lot::query()
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'lot_number'])
            ->map(fn (Lot $lot): array => ['id' => $lot->getKey(), 'label' => $lot->lot_number])
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getTraceProperty(): ?array
    {
        if ($this->lotId === null) {
            return null;
        }

        return app(LotTraceService::class)->trace(Lot::query()->with('product')->findOrFail($this->lotId));
    }
}
