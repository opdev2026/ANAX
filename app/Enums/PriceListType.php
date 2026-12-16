<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PriceListType: string implements HasLabel
{
    case Wholesale = 'wholesale';
    case Retail = 'retail';
    case Online = 'online';
    case Customer = 'customer';

    public function getLabel(): string
    {
        return match ($this) {
            self::Wholesale => 'Wholesale',
            self::Retail => 'Retail',
            self::Online => 'Online',
            self::Customer => 'Customer',
        };
    }
}
