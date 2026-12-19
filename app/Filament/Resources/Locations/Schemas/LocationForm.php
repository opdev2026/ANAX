<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\Zone;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Placement')->columns(2)->components([
                    Select::make('warehouse_id')
                        ->label('Warehouse')
                        ->options(fn (): array => Warehouse::query()->active()->orderBy('code')->pluck('code', 'id')->all())
                        ->required()
                        ->disabled(fn ($record): bool => $record !== null)
                        ->dehydrated(fn ($record): bool => $record === null),
                    Select::make('zone_id')
                        ->label('Zone')
                        ->options(fn (): array => Zone::query()->orderBy('code')->pluck('code', 'id')->all())
                        ->searchable()
                        ->placeholder('No zone'),
                ]),
                Section::make('Location')->columns(2)->components([
                    TextInput::make('code')
                        ->required()
                        ->maxLength(64)
                        ->disabled(fn ($record): bool => $record !== null)
                        ->dehydrated(fn ($record): bool => $record === null),
                    Select::make('type')->options(LocationType::class)->required(),
                    TextInput::make('aisle')->maxLength(16),
                    TextInput::make('rack')->maxLength(16),
                    TextInput::make('level')->maxLength(16),
                    TextInput::make('bin')->maxLength(16),
                    TextInput::make('pick_sequence')->numeric()->minValue(0),
                    Select::make('fixed_product_id')
                        ->label('Fixed product')
                        ->options(fn (): array => Product::query()->orderBy('sku')->limit(200)->pluck('sku', 'id')->all())
                        ->searchable()
                        ->placeholder('Any product'),
                    Select::make('allowed_status')->label('Accepts status')->options(StockStatus::class),
                    Toggle::make('is_pick_face')->label('Pick face'),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
                Section::make('Capacity limits')->columns(2)->components([
                    TextInput::make('min_qty')->label('Minimum quantity')->numeric(),
                    TextInput::make('max_qty')->label('Maximum quantity')->numeric(),
                    TextInput::make('capacity_pallets')->label('Pallet capacity')->numeric()->minValue(0),
                    TextInput::make('capacity_cuft')->label('Capacity (cu ft)')->numeric()->minValue(0),
                    TextInput::make('max_weight_lb')->label('Max weight (lb)')->numeric()->minValue(0),
                ]),
            ]);
    }
}
