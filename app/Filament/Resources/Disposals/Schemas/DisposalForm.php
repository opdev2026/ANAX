<?php

namespace App\Filament\Resources\Disposals\Schemas;

use App\Enums\DisposalType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\ReasonCode;
use App\Models\Warehouse;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class DisposalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Disposal')
                    ->schema([
                        Select::make('type')
                            ->label('Type')
                            ->options(DisposalType::class)
                            ->required()
                            ->default(DisposalType::Disposal->value)
                            ->live(),
                        Select::make('warehouse_id')
                            ->label('Warehouse')
                            ->options(fn (): array => Warehouse::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->live(),
                        Select::make('reason_code_id')
                            ->label('Reason')
                            ->options(fn (): array => ReasonCode::query()->where('type', 'disposal')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                        TextInput::make('recipient_name')
                            ->label('Recipient')
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => in_array($get('type'), [DisposalType::Sample->value, DisposalType::Donation->value], true)),
                        Textarea::make('recipient_details')->label('Recipient details')->rows(2)->maxLength(2000),
                        Textarea::make('notes')->rows(2)->maxLength(2000),
                    ]),
                Section::make('Lines')
                    ->schema([
                        Repeater::make('lines')
                            ->defaultItems(0)
                            ->addActionLabel('Add line')
                            ->schema([
                                Select::make('lot_id')
                                    ->label('Lot')
                                    ->options(fn (): array => DisposalForm::lotOptions())
                                    ->searchable()
                                    ->required(),
                                Select::make('location_id')
                                    ->label('Bin')
                                    ->options(fn (Get $get): array => DisposalForm::binOptions($get('../../warehouse_id')))
                                    ->required(),
                                TextInput::make('qty_base')
                                    ->label('Quantity (base units)')
                                    ->numeric()
                                    ->required()
                                    ->minValue(0.0001),
                            ])
                            ->columns(3),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * @return array<int, string>
     */
    public static function lotOptions(): array
    {
        return Lot::query()
            ->with('product:id,sku')
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'product_id', 'lot_number'])
            ->mapWithKeys(fn (Lot $lot): array => [$lot->getKey() => $lot->product->sku.' · '.($lot->lot_number ?? 'Lot #'.$lot->getKey())])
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
