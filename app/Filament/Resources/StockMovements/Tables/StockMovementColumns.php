<?php

namespace App\Filament\Resources\StockMovements\Tables;

use Filament\Tables\Columns\TextColumn;

/**
 * Columns of a ledger row. Unit and total cost are shown only to users who may view cost.
 */
class StockMovementColumns
{
    /**
     * @return array<int, TextColumn>
     */
    public static function make(): array
    {
        return [
            TextColumn::make('id')->sortable(),
            TextColumn::make('occurred_at')->label('Occurred')->dateTime()->sortable(),
            TextColumn::make('type')->badge(),
            TextColumn::make('product.sku')->label('SKU')->searchable(),
            TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
            TextColumn::make('fromLocation.code')->label('From')->placeholder('—'),
            TextColumn::make('toLocation.code')->label('To')->placeholder('—'),
            TextColumn::make('from_status')->label('From status')->badge()->placeholder('—'),
            TextColumn::make('to_status')->label('To status')->badge()->placeholder('—'),
            TextColumn::make('qty')->numeric(decimalPlaces: 2),
            TextColumn::make('user.name')->label('By')->placeholder('System'),
            TextColumn::make('reverses_movement_id')->label('Reverses')->placeholder('—'),
            TextColumn::make('unit_cost_cents')->label('Unit cost (¢)')
                ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
            TextColumn::make('total_cost_cents')->label('Total cost (¢)')
                ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
        ];
    }
}
