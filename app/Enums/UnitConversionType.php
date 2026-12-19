<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnitConversionType: string implements HasLabel
{
    case Break = 'break';
    case Repack = 'repack';

    public function getLabel(): string
    {
        return match ($this) {
            self::Break => 'Break',
            self::Repack => 'Repack',
        };
    }
}
