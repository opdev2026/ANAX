<?php

namespace App\Filament\Resources\StockBalances;

use App\Filament\Resources\StockBalances\Pages\ListStockBalances;
use App\Filament\Resources\StockBalances\Tables\StockBalanceColumns;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Inventory\WarehouseAccessService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock on hand, one row per balance. Read-only: stock moves through the ledger, never by editing a balance.
 */
class StockBalanceResource extends Resource
{
    protected static ?string $model = StockBalance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCubeTransparent;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock on hand';

    protected static ?string $pluralModelLabel = 'stock on hand';

    protected static ?string $modelLabel = 'stock on hand';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => static::visibleQuery($query, auth()->user()))
            ->columns(StockBalanceColumns::make())
            ->defaultSort('id', 'desc');
    }

    /**
     * Balances of the warehouses the user may see, with the relations the columns read.
     */
    public static function visibleQuery(Builder $query, ?User $user): Builder
    {
        return app(WarehouseAccessService::class)
            ->scopeToVisibleWarehouses($query->with(['product', 'lot', 'location', 'pallet']), $user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockBalances::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
