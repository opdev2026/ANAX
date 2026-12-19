<?php

namespace App\Filament\Resources\PutawayTasks;

use App\Filament\Resources\PutawayTasks\Pages\ListPutawayTasks;
use App\Filament\Resources\PutawayTasks\Tables\PutawayTasksTable;
use App\Models\PutawayTask;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Put-away tasks are created by confirming receipts and completed at the warehouse page. Here they are listed, assigned
 * and cancelled.
 */
class PutawayTaskResource extends Resource
{
    protected static ?string $model = PutawayTask::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownOnSquareStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $modelLabel = 'put-away task';

    protected static ?string $pluralModelLabel = 'put-away tasks';

    public static function table(Table $table): Table
    {
        return PutawayTasksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPutawayTasks::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
