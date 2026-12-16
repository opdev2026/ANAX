<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PriceAdjustmentMode: string implements HasLabel
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Percent => 'Percent change',
            self::Fixed => 'Fixed amount change',
        };
    }
}
