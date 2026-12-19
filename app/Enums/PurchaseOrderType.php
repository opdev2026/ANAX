<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PurchaseOrderType: string implements HasLabel
{
    case Regular = 'regular';
    case Closeout = 'closeout';
    case SpotBuy = 'spot_buy';

    /**
     * Closeout and spot buys carry lot expiry, condition and margin fields on each line.
     */
    public function carriesLotDetails(): bool
    {
        return $this !== self::Regular;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::Closeout => 'Closeout',
            self::SpotBuy => 'Spot buy',
        };
    }
}
