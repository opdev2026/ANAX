<?php

namespace App\Filament\Resources\Transfers\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transfer lines, read only. Quantities sent and received, and the shortfall, are recorded by the shipping and receiving steps.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Lines';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'fromLocation', 'toLocation', 'varianceReasonCode']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.sku')->label('SKU'),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('fromLocation.code')->label('From bin'),
                TextColumn::make('toLocation.code')->label('To bin')->placeholder('Receiving'),
                TextColumn::make('qty_sent')->label('Sent'),
                TextColumn::make('qty_received')->label('Received')->placeholder('—'),
                TextColumn::make('variance_qty')->label('Shortfall')->placeholder('—'),
                TextColumn::make('varianceReasonCode.name')->label('Write-off reason')->placeholder('—'),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
