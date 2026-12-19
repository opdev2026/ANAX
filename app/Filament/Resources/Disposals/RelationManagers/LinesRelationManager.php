<?php

namespace App\Filament\Resources\Disposals\RelationManagers;

use App\Filament\Components\MoneyInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Disposal lines, read only: they are entered when the disposal is created.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Lines';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'location']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.sku')->label('SKU'),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('location.code')->label('Bin'),
                TextColumn::make('qty_base')->label('Quantity'),
                TextColumn::make('unit_cost_cents')
                    ->label('Unit cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('value_cents')
                    ->label('Value')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
