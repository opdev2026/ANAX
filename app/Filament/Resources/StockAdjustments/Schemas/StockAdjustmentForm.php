<?php

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ReasonCode;
use App\Models\Warehouse;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class StockAdjustmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Adjustment')
                    ->schema([
                        Select::make('warehouse_id')
                            ->label('Warehouse')
                            ->options(fn (): array => Warehouse::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->live(),
                        Select::make('reason_code_id')
                            ->label('Default reason')
                            ->options(fn (): array => ReasonCode::query()->where('type', 'adjustment')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                        Textarea::make('notes')->rows(2)->maxLength(2000),
                    ]),
                Section::make('Lines')
                    ->schema([
                        Repeater::make('lines')
                            ->defaultItems(0)
                            ->addActionLabel('Add line')
                            ->schema([
                                Select::make('product_id')
                                    ->label('Product')
                                    ->options(fn (): array => Product::query()->orderBy('sku')->limit(200)->pluck('sku', 'id')->all())
                                    ->searchable()
                                    ->required()
                                    ->live(),
                                Select::make('lot_id')
                                    ->label('Lot')
                                    ->options(fn (Get $get): array => self::lotOptions($get('product_id')))
                                    ->required(),
                                Select::make('location_id')
                                    ->label('Bin')
                                    ->options(fn (Get $get): array => self::binOptions($get('../../warehouse_id')))
                                    ->required(),
                                TextInput::make('qty_delta')
                                    ->label('Quantity change (base units, negative removes)')
                                    ->numeric()
                                    ->required()
                                    ->notIn([0]),
                                Select::make('reason_code_id')
                                    ->label('Reason')
                                    ->options(fn (): array => ReasonCode::query()->where('type', 'adjustment')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                                TextInput::make('note')->maxLength(500),
                            ])
                            ->columns(2),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * @return array<int, string>
     */
    public static function lotOptions(mixed $productId): array
    {
        if (blank($productId)) {
            return [];
        }

        return Lot::query()
            ->where('product_id', (int) $productId)
            ->orderBy('id')
            ->get(['id', 'lot_number'])
            ->mapWithKeys(fn (Lot $lot): array => [$lot->getKey() => $lot->lot_number ?? 'Lot #'.$lot->getKey()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function binOptions(mixed $warehouseId): array
    {
        if (blank($warehouseId)) {
            return [];
        }

        return Location::query()
            ->where('warehouse_id', (int) $warehouseId)
            ->where('is_active', true)
            ->orderBy('code')
            ->pluck('code', 'id')
            ->all();
    }
}
