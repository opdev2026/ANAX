<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ProductType: string implements HasColor, HasLabel
{
    case Regular = 'regular';
    case Closeout = 'closeout';

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::Closeout => 'Closeout',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Regular => 'gray',
            self::Closeout => 'warning',
        };
    }
}
