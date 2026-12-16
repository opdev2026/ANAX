<?php

namespace App\Filament\Components;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;

/**
 * Quantity breaks for one price row: from this quantity (in the row's unit) the break price applies.
 */
class PriceBreaksRepeater
{
    public static function make(): Repeater
    {
        return Repeater::make('breaks')
            ->label('Quantity breaks')
            ->columns(2)
            ->defaultItems(0)
            ->addActionLabel('Add break')
            ->schema([
                TextInput::make('min_qty')
                    ->label('From quantity')
                    ->numeric()
                    ->minValue(0.0001)
                    ->required(),
                MoneyInput::make('price_cents')
                    ->label('Price per unit')
                    ->required(),
            ]);
    }
}
