<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnitCode: string implements HasLabel
{
    case Piece = 'piece';
    case Package = 'package';
    case Dozen = 'dozen';
    case Carton = 'carton';
    case Pallet = 'pallet';
    case Custom = 'custom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Piece => 'Piece',
            self::Package => 'Package',
            self::Dozen => 'Dozen',
            self::Carton => 'Carton',
            self::Pallet => 'Pallet',
            self::Custom => 'Custom',
        };
    }
}
