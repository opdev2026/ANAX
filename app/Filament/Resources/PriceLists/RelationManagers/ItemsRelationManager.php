<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Enums\PriceAdjustmentMode;
use App\Filament\Components\MoneyInput;
use App\Filament\Components\PriceAdjustmentFields;
use App\Filament\Components\PriceBreaksRepeater;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Pricing\PriceService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Prices in one list. New prices and bulk changes always add effective rows through PriceService.
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Prices';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'unit.unitOfMeasure', 'variant'])->withCount('breaks'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('product.name')->label('Product')->searchable()->limit(40),
                TextColumn::make('unit.label')->label('Unit'),
                TextColumn::make('price_cents')
                    ->label('Price')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('breaks_count')->label('Breaks')->counts('breaks'),
                TextColumn::make('effective_from')->label('From')->date()->sortable(),
                TextColumn::make('effective_to')->label('To')->date()->placeholder('Open'),
                TextColumn::make('approval_status')->label('Status')->badge(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add price')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('set_price'))
                    ->schema([
                        Select::make('product_id')
                            ->label('Product')
                            ->searchable()
                            ->required()
                            ->live()
                            ->getSearchResultsUsing(fn (string $search): array => Product::query()
                                ->where(fn (Builder $match) => $match->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                                ->orderBy('sku')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(fn (Product $product): array => [$product->getKey() => "{$product->sku} {$product->name}"])
                                ->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Product::query()->whereKey($value)->value('sku')),
                        Select::make('product_unit_id')
                            ->label('Unit')
                            ->required()
                            ->options(fn (Get $get): array => filled($get('product_id'))
                                ? ProductUnit::query()
                                    ->where('product_id', $get('product_id'))
                                    ->with('unitOfMeasure')
                                    ->get()
                                    ->mapWithKeys(fn (ProductUnit $unit): array => [$unit->getKey() => $unit->label])
                                    ->all()
                                : []),
                        MoneyInput::make('price_cents')->label('Price per unit')->required(),
                        DatePicker::make('effective_from')->label('Effective from')->default(now()->toDateString())->required(),
                        DatePicker::make('effective_to')->label('Effective to (optional)'),
                        PriceBreaksRepeater::make(),
                    ])
                    ->using(function (array $data, PriceService $prices, RelationManager $livewire): PriceListItem {
                        $item = $prices->setPrice(
                            priceList: $livewire->getOwnerRecord(),
                            product: Product::query()->findOrFail($data['product_id']),
                            unit: ProductUnit::query()->findOrFail($data['product_unit_id']),
                            priceCents: (int) $data['price_cents'],
                            effectiveFrom: Carbon::parse($data['effective_from']),
                            breaks: $data['breaks'] ?? [],
                            actor: auth()->user(),
                        );

                        Notification::make()
                            ->title($item->approval_status->value === 'pending' ? 'Price saved, waiting for owner approval' : 'Price saved')
                            ->success()
                            ->send();

                        return $item;
                    }),
                self::copyFromListAction(),
            ])
            ->toolbarActions([
                BulkAction::make('adjustByPercent')
                    ->label('Adjust prices')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('bulk_update_price'))
                    ->schema(PriceAdjustmentFields::make())
                    ->action(function (Collection $records, array $data, PriceService $prices): void {
                        $changed = $prices->adjustItems(
                            $records->filter(fn (PriceListItem $item): bool => $item->effective_to === null && $item->approval_status->value === 'approved')->values(),
                            PriceAdjustmentMode::from($data['mode']),
                            (float) $data['amount'],
                            Carbon::parse($data['effective_from']),
                            auth()->user(),
                        );

                        Notification::make()->title("{$changed} price(s) changed")->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('id', 'desc');
    }

    protected function canCreate(): bool
    {
        return (bool) auth()->user()?->can('set_price');
    }

    protected function canEdit(Model $record): bool
    {
        return false;
    }

    protected function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * Copies the current prices of another list into this one (optionally changed by a percent or fixed amount).
     */
    private static function copyFromListAction(): Action
    {
        return Action::make('copyFromList')
            ->label('Copy from list')
            ->visible(fn (): bool => (bool) auth()->user()?->can('set_price'))
            ->schema([
                Select::make('source_price_list_id')
                    ->label('Copy prices from')
                    ->options(fn (RelationManager $livewire): array => PriceList::query()
                        ->whereNot('id', $livewire->getOwnerRecord()->getKey())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->required(),
                ...PriceAdjustmentFields::make(),
            ])
            ->action(function (array $data, RelationManager $livewire, PriceService $prices): void {
                $copied = $prices->copyFromList(
                    target: $livewire->getOwnerRecord(),
                    source: PriceList::query()->findOrFail($data['source_price_list_id']),
                    mode: PriceAdjustmentMode::from($data['mode']),
                    amount: (float) $data['amount'],
                    effectiveFrom: Carbon::parse($data['effective_from']),
                    actor: auth()->user(),
                );

                Notification::make()->title("{$copied} price(s) copied")->success()->send();
            });
    }
}
