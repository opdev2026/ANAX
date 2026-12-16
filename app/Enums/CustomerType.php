<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CustomerType: string implements HasLabel
{
    case Wholesale = 'wholesale';
    case Retail = 'retail';
    case Online = 'online';

    /**
     * Wholesale accounts need an approved resale permit before their first order.
     */
    public function requiresApproval(): bool
    {
        return $this === self::Wholesale;
    }

    /**
     * The price list a new customer of this type is given by default.
     */
    public function defaultPriceListType(): PriceListType
    {
        return match ($this) {
            self::Wholesale => PriceListType::Wholesale,
            self::Retail => PriceListType::Retail,
            self::Online => PriceListType::Online,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Wholesale => 'Wholesale',
            self::Retail => 'Retail',
            self::Online => 'Online',
        };
    }
}
