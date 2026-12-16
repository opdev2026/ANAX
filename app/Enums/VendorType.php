<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum VendorType: string implements HasLabel
{
    case Manufacturer = 'manufacturer';
    case BrandOwner = 'brand_owner';
    case Distributor = 'distributor';
    case CloseoutSource = 'closeout_source';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manufacturer => 'Manufacturer',
            self::BrandOwner => 'Brand owner',
            self::Distributor => 'Distributor',
            self::CloseoutSource => 'Closeout source',
        };
    }
}
