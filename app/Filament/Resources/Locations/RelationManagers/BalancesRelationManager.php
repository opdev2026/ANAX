<?php

namespace App\Filament\Resources\Locations\RelationManagers;

use App\Filament\Resources\StockBalances\Tables\StockBalanceColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is sitting in one location, read-only: stock moves through the ledger actions, never by editing here.
 */
class BalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'balances';

    protected static ?string $title = 'Stock here';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'location', 'pallet']))
            ->columns(StockBalanceColumns::make())
            ->paginated(false)
            ->defaultSort('id', 'desc');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
