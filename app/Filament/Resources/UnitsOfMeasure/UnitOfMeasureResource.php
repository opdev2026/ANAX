<?php

namespace App\Filament\Resources\UnitsOfMeasure;

use App\Filament\Resources\UnitsOfMeasure\Pages\CreateUnitOfMeasure;
use App\Filament\Resources\UnitsOfMeasure\Pages\EditUnitOfMeasure;
use App\Filament\Resources\UnitsOfMeasure\Pages\ListUnitsOfMeasure;
use App\Filament\Resources\UnitsOfMeasure\Schemas\UnitOfMeasureForm;
use App\Filament\Resources\UnitsOfMeasure\Tables\UnitsOfMeasureTable;
use App\Models\UnitOfMeasure;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Global unit list (owner only, see UnitOfMeasurePolicy).
 */
class UnitOfMeasureResource extends Resource
{
    protected static ?string $model = UnitOfMeasure::class;

    protected static ?string $slug = 'units-of-measure';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?string $modelLabel = 'unit of measure';

    protected static ?string $pluralModelLabel = 'units of measure';

    protected static ?string $navigationLabel = 'Units of measure';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UnitOfMeasureForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UnitsOfMeasureTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnitsOfMeasure::route('/'),
            'create' => CreateUnitOfMeasure::route('/create'),
            'edit' => EditUnitOfMeasure::route('/{record}/edit'),
        ];
    }
}
