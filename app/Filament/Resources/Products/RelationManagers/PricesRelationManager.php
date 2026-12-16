<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Components\MoneyInput;
use App\Filament\Components\PriceBreaksRepeater;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use App\Services\Pricing\PriceService;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Prices of one product across price lists. Rows are never edited in place: a new price closes the old one.
 */
class PricesRelationManager extends RelationManager
{
    protected static string $relationship = 'priceListItems';

    protected static ?string $title = 'Prices';

    protected static ?string $recordTitleAttribute = 'price_cents';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['priceList', 'unit.unitOfMeasure'])->withCount('breaks'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('priceList.name')->label('Price list'),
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
                    ->label('Set price')
                    ->schema([
                        Select::make('price_list_id')
                            ->label('Price list')
                            ->options(fn (): array => PriceList::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required(),
                        Select::make('product_unit_id')
                            ->label('Unit')
                            ->options(fn (PricesRelationManager $livewire): array => $livewire->getOwnerRecord()
                                ->units()->with('unitOfMeasure')->get()
                                ->mapWithKeys(fn (ProductUnit $unit): array => [$unit->getKey() => $unit->label])
                                ->all())
                            ->required(),
                        MoneyInput::make('price_cents')->label('Price per unit')->required(),
                        DatePicker::make('effective_from')->label('Effective from')->default(now()->toDateString())->required(),
                        DatePicker::make('effective_to')->label('Effective to (optional)'),
                        PriceBreaksRepeater::make(),
                    ])
                    ->using(function (array $data, PricesRelationManager $livewire, PriceService $prices): PriceListItem {
                        $product = $livewire->getOwnerRecord();
                        $unit = ProductUnit::query()->where('product_id', $product->getKey())->findOrFail($data['product_unit_id']);

                        $item = $prices->setPrice(
                            priceList: PriceList::query()->findOrFail($data['price_list_id']),
                            product: $product,
                            unit: $unit,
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
                    })
                    ->visible(fn (): bool => (bool) auth()->user()?->can('set_price')),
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
}
