<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LabelType: string implements HasLabel
{
    case Product = 'product';
    case Carton = 'carton';
    case Pallet = 'pallet';
    case Bin = 'bin';
    case Internal = 'internal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Product => 'Product',
            self::Carton => 'Carton',
            self::Pallet => 'Pallet',
            self::Bin => 'Bin',
            self::Internal => 'Internal barcode',
        };
    }
}
