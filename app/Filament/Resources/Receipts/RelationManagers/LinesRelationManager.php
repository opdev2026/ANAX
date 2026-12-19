<?php

namespace App\Filament\Resources\Receipts\RelationManagers;

use App\Filament\Components\MoneyInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Receipt lines, read only. Unit cost shows only with view_cost.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Lines';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'unit']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('uom_qty')->label('Quantity (unit)'),
                TextColumn::make('unit.label')->label('Unit')->placeholder('—'),
                TextColumn::make('qty_base')->label('Pieces'),
                TextColumn::make('qty_damaged_base')->label('Damaged'),
                TextColumn::make('over_receipt_base')->label('Over receipt'),
                TextColumn::make('outcome')->badge(),
                IconColumn::make('is_unplanned')->label('Unplanned')->boolean(),
                TextColumn::make('unit_cost_cents')->label('Unit cost (per piece)')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('discrepancy_note')->placeholder('—'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
