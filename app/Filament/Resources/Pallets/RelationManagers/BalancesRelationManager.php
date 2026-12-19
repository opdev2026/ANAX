<?php

namespace App\Filament\Resources\Pallets\RelationManagers;

use App\Filament\Resources\StockBalances\Tables\StockBalanceColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'balances';

    protected static ?string $title = 'Contents';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'location', 'pallet']))
            ->columns(StockBalanceColumns::make())
            ->defaultSort('id', 'desc')
            ->paginated(false);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
