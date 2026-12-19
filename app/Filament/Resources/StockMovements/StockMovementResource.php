<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\MovementType;
use App\Filament\Resources\StockMovements\Actions\StockMovementActions;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\StockMovements\Pages\ViewStockMovement;
use App\Filament\Resources\StockMovements\Schemas\StockMovementInfolist;
use App\Filament\Resources\StockMovements\Tables\StockMovementColumns;
use App\Models\StockMovement;
use App\Services\Inventory\WarehouseAccessService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The movement ledger. Read-only: corrections are reversals, which write new rows.
 */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Movement ledger';

    protected static ?string $modelLabel = 'stock movement';

    public static function infolist(Schema $schema): Schema
    {
        return StockMovementInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->with(['product', 'lot', 'fromLocation', 'toLocation', 'user', 'reversedBy']);

                return app(WarehouseAccessService::class)->scopeToVisibleWarehouses($query, auth()->user());
            })
            ->columns(StockMovementColumns::make())
            ->filters([
                SelectFilter::make('type')->options(MovementType::class),
            ])
            ->recordActions([
                StockMovementActions::reverse(),
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
            'view' => ViewStockMovement::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
