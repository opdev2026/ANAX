<?php

namespace App\Filament\Resources\StockCounts;

use App\Filament\Resources\StockCounts\Pages\CreateStockCount;
use App\Filament\Resources\StockCounts\Pages\ListStockCounts;
use App\Filament\Resources\StockCounts\Pages\ViewStockCount;
use App\Filament\Resources\StockCounts\RelationManagers\LinesRelationManager;
use App\Filament\Resources\StockCounts\Schemas\StockCountForm;
use App\Filament\Resources\StockCounts\Schemas\StockCountInfolist;
use App\Filament\Resources\StockCounts\Tables\StockCountsTable;
use App\Models\StockCount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock counts. Scheduled and started here; counters record their quantities at the warehouse count sheet, where expected
 * quantities are never shown. Managers see expectations and variances in the lines relation manager.
 */
class StockCountResource extends Resource
{
    protected static ?string $model = StockCount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory control';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'stock count';

    protected static ?string $pluralModelLabel = 'stock counts';

    public static function form(Schema $schema): Schema
    {
        return StockCountForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StockCountInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StockCountsTable::configure($table);
    }

    /**
     * Warehouse, assignments and the adjustment are loaded with the count, so its page adds no per-row queries.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['warehouse', 'assignments.user', 'adjustment']);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockCounts::route('/'),
            'create' => CreateStockCount::route('/create'),
            'view' => ViewStockCount::route('/{record}'),
        ];
    }
}
