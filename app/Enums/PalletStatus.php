<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PalletStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Closed = 'closed';
    case Shipped = 'shipped';
    case Dissolved = 'dissolved';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Closed => 'Closed',
            self::Shipped => 'Shipped',
            self::Dissolved => 'Dissolved',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'success',
            self::Closed => 'info',
            self::Shipped => 'gray',
            self::Dissolved => 'warning',
        };
    }
}
