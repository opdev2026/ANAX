<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum VendorStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Inactive = 'inactive';

    /**
     * Only active vendors can receive new purchase orders (validated in Phase 05).
     */
    public function acceptsNewOrders(): bool
    {
        return $this === self::Active;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::OnHold => 'On hold',
            self::Inactive => 'Inactive',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::OnHold => 'warning',
            self::Inactive => 'gray',
        };
    }
}
