<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ChargeType: string implements HasLabel
{
    case Freight = 'freight';
    case Duty = 'duty';
    case Brokerage = 'brokerage';
    case Handling = 'handling';
    case PalletFee = 'pallet_fee';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Freight => 'Freight',
            self::Duty => 'Duty',
            self::Brokerage => 'Brokerage',
            self::Handling => 'Handling',
            self::PalletFee => 'Pallet fee',
            self::Other => 'Other',
        };
    }
}
