<?php

namespace App\Filament\Resources\UnitConversions;

use App\Filament\Resources\UnitConversions\Pages\ListUnitConversions;
use App\Models\UnitConversion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Unit breaks and repacks, read only. They are made at the warehouse break desk or during picking.
 */
class UnitConversionResource extends Resource
{
    protected static ?string $model = UnitConversion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsPointingOut;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory control';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'unit conversion';

    protected static ?string $pluralModelLabel = 'unit conversions';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'location', 'fromUnit.unitOfMeasure', 'toUnit.unitOfMeasure', 'user']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Conversion #')->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('location.code')->label('Bin'),
                TextColumn::make('from_uom_qty')->label('From qty'),
                TextColumn::make('to_uom_qty')->label('To qty'),
                TextColumn::make('user.name')->label('By')->placeholder('—'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnitConversions::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
