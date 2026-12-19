<?php

namespace App\Filament\Resources\Transfers\Schemas;

use App\Enums\TransferType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Warehouse;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Transfer')
                    ->schema([
                        Select::make('type')
                            ->label('Type')
                            ->options(TransferType::class)
                            ->required()
                            ->default(TransferType::BinToBin->value)
                            ->live(),
                        Select::make('from_warehouse_id')
                            ->label('From warehouse')
                            ->options(fn (): array => Warehouse::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->live(),
                        Select::make('to_warehouse_id')
                            ->label('To warehouse')
                            ->options(fn (): array => Warehouse::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required(fn (Get $get): bool => $get('type') === TransferType::WarehouseToWarehouse->value)
                            ->visible(fn (Get $get): bool => $get('type') === TransferType::WarehouseToWarehouse->value),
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
                                    ->options(fn (Get $get): array => TransferForm::lotOptions($get('product_id')))
                                    ->required(),
                                Select::make('from_location_id')
                                    ->label('From bin')
                                    ->options(fn (Get $get): array => TransferForm::binOptions($get('../../from_warehouse_id')))
                                    ->required(),
                                Select::make('to_location_id')
                                    ->label('To bin (bin to bin only)')
                                    ->options(fn (Get $get): array => TransferForm::binOptions($get('../../to_warehouse_id') ?? $get('../../from_warehouse_id')))
                                    ->required(fn (Get $get): bool => $get('../../type') === TransferType::BinToBin->value),
                                TextInput::make('qty_sent')
                                    ->label('Quantity (base units)')
                                    ->numeric()
                                    ->required()
                                    ->minValue(0.0001),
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
