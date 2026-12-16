<?php

namespace App\Filament\Components;

use App\Enums\PriceAdjustmentMode;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/**
 * Inputs for bulk price changes: a percent or a fixed amount (dollars, may be negative), effective from a date.
 */
class PriceAdjustmentFields
{
    /**
     * @return array<int, Component>
     */
    public static function make(): array
    {
        return [
            Select::make('mode')
                ->label('Change by')
                ->options(PriceAdjustmentMode::class)
                ->default(PriceAdjustmentMode::Percent->value)
                ->required(),
            TextInput::make('amount')
                ->label('Amount')
                ->helperText('Percent: 5 means +5%, -10 means -10%. Fixed: dollars added to each price, may be negative.')
                ->numeric()
                ->required(),
            DatePicker::make('effective_from')
                ->label('Effective from')
                ->default(now()->toDateString())
                ->required(),
        ];
    }
}
