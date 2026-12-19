<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StockStatus: string implements HasColor, HasLabel
{
    case Available = 'available';
    case Quarantine = 'quarantine';
    case OnHold = 'on_hold';
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Returned = 'returned';

    /**
     * Only Available stock can be reserved, picked or sold.
     */
    public function isSellable(): bool
    {
        return $this === self::Available;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Quarantine => 'Quarantine',
            self::OnHold => 'On hold',
            self::Damaged => 'Damaged',
            self::Expired => 'Expired',
            self::Returned => 'Returned',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Quarantine, self::OnHold, self::Returned => 'warning',
            self::Damaged, self::Expired => 'danger',
        };
    }
}
