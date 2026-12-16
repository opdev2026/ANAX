<?php

namespace App\Filament\Components;

use App\Enums\BarcodeType;
use App\Enums\UnitCode;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\UnitOfMeasure;
use App\Rules\UniqueBarcode;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Units of a product with their barcodes nested inside each unit. The pallet helper (cartons per pallet) is
 * display-only: the factor it sets is what gets saved.
 */
class ProductUnitsRepeater
{
    /**
     * @param  bool  $creating  On create the piece unit is added by ProductService; on edit it must stay in the list.
     */
    public static function make(bool $creating = false): Repeater
    {
        $units = UnitOfMeasure::query()->orderBy('id')->get(['id', 'name', 'code']);

        $baseId = (int) $units->firstWhere('code', UnitCode::Piece)?->getKey();
        $isBaseRecord = static fn (?ProductUnit $record): bool => $record !== null && (int) $record->unit_of_measure_id === $baseId;

        $cartonId = (int) $units->firstWhere('code', UnitCode::Carton)?->getKey();
        $palletId = (int) $units->firstWhere('code', UnitCode::Pallet)?->getKey();

        return Repeater::make('units')
            ->relationship()
            ->label('Units of measure')
            ->columns(4)
            ->defaultItems(0)
            ->addActionLabel('Add unit')
            ->deleteAction(fn (Action $action): Action => $action->hidden(
                fn (array $arguments, Repeater $component): bool => (int) ($component->getRawState()[$arguments['item'] ?? '']['unit_of_measure_id'] ?? 0) === $baseId,
            ))
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($creating, $baseId): void {
                $hasBaseUnit = collect(is_array($value) ? $value : [])
                    ->contains(fn (mixed $unit): bool => is_array($unit) && (int) ($unit['unit_of_measure_id'] ?? 0) === $baseId);

                if (! $creating && ! $hasBaseUnit) {
                    $fail('The base unit (piece) cannot be removed.');
                }
            })
            ->schema([
                Select::make('unit_of_measure_id')
                    ->label('Unit')
                    ->options($units->pluck('name', 'id')->all())
                    ->required()
                    ->distinct()
                    ->disabled($isBaseRecord)
                    ->dehydrated(fn (?ProductUnit $record): bool => ! $isBaseRecord($record)),
                TextInput::make('factor')
                    ->label('Base units (pieces) per unit')
                    ->helperText('Piece = 1.')
                    ->numeric()
                    ->minValue(0.0001)
                    ->required()
                    ->disabled($isBaseRecord)
                    ->dehydrated(fn (?ProductUnit $record): bool => ! $isBaseRecord($record)),
                TextInput::make('cartons_per_pallet')
                    ->label('Cartons per pallet')
                    ->helperText('Sets the factor to cartons per pallet x carton factor.')
                    ->numeric()
                    ->minValue(1)
                    ->dehydrated(false)
                    ->visibleJs("(\$get('unit_of_measure_id') ?? '') == '{$palletId}'")
                    ->afterStateHydrated(function (Get $get, Set $set, ?ProductUnit $record) use ($cartonId, $palletId): void {
                        if ($record === null || (int) $get('unit_of_measure_id') !== $palletId) {
                            return;
                        }

                        $carton = collect($get('../../units') ?? [])
                            ->first(fn (array $unit): bool => (int) ($unit['unit_of_measure_id'] ?? 0) === $cartonId);

                        $cartonFactor = (float) ($carton['factor'] ?? 0);

                        if ($cartonFactor > 0) {
                            $set('cartons_per_pallet', (int) round((float) $record->factor / $cartonFactor));
                        }
                    })
                    ->afterStateUpdatedJs(str_replace('CARTON_ID', (string) $cartonId, <<<'JS'
                        const units = $get('../../units') ?? {};
                        const carton = Object.values(units).find((unit) => String(unit.unit_of_measure_id) === 'CARTON_ID');
                        $set('factor', carton && Number(carton.factor) > 0
                            ? Number((Number($state) * Number(carton.factor)).toFixed(4))
                            : null);
                        JS)),
                Toggle::make('can_buy')->label('Buy'),
                Toggle::make('can_sell')->label('Sell')->default(true),
                Toggle::make('can_sell_retail')->label('Sell retail'),
                Toggle::make('is_default_purchase')->label('Default purchase unit'),
                Toggle::make('is_default_sale')->label('Default sale unit'),
                TextInput::make('weight_lb')->label('Weight (lb)')->numeric()->minValue(0),
                TextInput::make('length_in')->label('Length (in)')->numeric()->minValue(0),
                TextInput::make('width_in')->label('Width (in)')->numeric()->minValue(0),
                TextInput::make('height_in')->label('Height (in)')->numeric()->minValue(0),
                Repeater::make('barcodes')
                    ->relationship()
                    ->label('Barcodes')
                    ->columns(3)
                    ->defaultItems(0)
                    ->addActionLabel('Add barcode')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('barcode')
                            ->required()
                            ->maxLength(255)
                            ->rule(fn (?ProductBarcode $record): UniqueBarcode => new UniqueBarcode($record?->getKey())),
                        Select::make('type')
                            ->label('Type')
                            ->options(BarcodeType::class)
                            ->default(BarcodeType::Upc->value)
                            ->required(),
                        Toggle::make('is_primary')->label('Primary'),
                    ]),
            ]);
    }
}
