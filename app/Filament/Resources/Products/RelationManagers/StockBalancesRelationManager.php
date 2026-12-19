<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\StockBalances\Tables\StockBalanceColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock on hand of one product, read-only.
 */
class StockBalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'stockBalances';

    protected static ?string $title = 'Stock on hand';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'location', 'pallet']))
            ->columns(StockBalanceColumns::make(withProduct: false))
            ->defaultSort('id', 'desc')
            ->paginated(false);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
