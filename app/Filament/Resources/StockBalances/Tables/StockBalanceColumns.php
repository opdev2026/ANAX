<?php

namespace App\Filament\Resources\StockBalances\Tables;

use Filament\Tables\Columns\TextColumn;

/**
 * Columns of a stock balance row, shared by the stock on hand list and the stock tabs of product, lot, location
 * and pallet. Carries no cost on purpose: the Inventory role sees quantities and dates only.
 */
class StockBalanceColumns
{
    /**
     * @return array<int, TextColumn>
     */
    public static function make(bool $withProduct = true): array
    {
        $columns = [TextColumn::make('id')->sortable()];

        if ($withProduct) {
            $columns[] = TextColumn::make('product.sku')->label('SKU')->searchable();
            $columns[] = TextColumn::make('product.name')->label('Product');
        }

        return [
            ...$columns,
            TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
            TextColumn::make('location.code')->label('Location'),
            TextColumn::make('pallet.code')->label('Pallet')->placeholder('—'),
            TextColumn::make('status')->badge(),
            TextColumn::make('qty_on_hand')->label('On hand')->numeric(decimalPlaces: 2),
            TextColumn::make('qty_reserved')->label('Reserved')->numeric(decimalPlaces: 2),
            TextColumn::make('qty_available')->label('Available')->numeric(decimalPlaces: 2),
        ];
    }
}
