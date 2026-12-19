<?php

namespace App\Filament\Resources\KitBuilds;

use App\Filament\Resources\KitBuilds\Pages\ListKitBuilds;
use App\Filament\Resources\KitBuilds\Tables\KitBuildsTable;
use App\Models\KitBuild;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kit history: builds and breaks, read only. They are made at the warehouse kit desk, where the components are scanned.
 */
class KitBuildResource extends Resource
{
    protected static ?string $model = KitBuild::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCubeTransparent;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory control';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'kit build';

    protected static ?string $pluralModelLabel = 'kit builds';

    public static function table(Table $table): Table
    {
        return KitBuildsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['kitProduct', 'warehouse', 'location', 'kitLot', 'user']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKitBuilds::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
