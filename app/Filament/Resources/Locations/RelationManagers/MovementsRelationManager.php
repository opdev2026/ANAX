<?php

namespace App\Filament\Resources\Locations\RelationManagers;

use App\Filament\Resources\StockMovements\Tables\StockMovementColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movementsIn';

    protected static ?string $title = 'Movements in';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'fromLocation', 'toLocation', 'user']))
            ->columns(StockMovementColumns::make())
            ->paginated(false)
            ->defaultSort('id', 'desc');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
