<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentTermType: string implements HasLabel
{
    case Cod = 'cod';
    case Prepaid = 'prepaid';
    case Net = 'net';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cod => 'Cash on delivery',
            self::Prepaid => 'Prepaid',
            self::Net => 'Net',
        };
    }
}
