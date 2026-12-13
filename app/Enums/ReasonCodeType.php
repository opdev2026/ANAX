<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ReasonCodeType: string implements HasLabel
{
    case Adjustment = 'adjustment';
    case Return = 'return';
    case Void = 'void';
    case Refund = 'refund';
    case Disposal = 'disposal';
    case PriceOverride = 'price_override';
    case PayOut = 'pay_out';
    case LotOverride = 'lot_override';
    case Rejection = 'rejection';

    public function getLabel(): string
    {
        return match ($this) {
            self::Adjustment => 'Adjustment',
            self::Return => 'Return',
            self::Void => 'Void',
            self::Refund => 'Refund',
            self::Disposal => 'Disposal',
            self::PriceOverride => 'Price override',
            self::PayOut => 'Pay out',
            self::LotOverride => 'Lot override',
            self::Rejection => 'Rejection',
        };
    }
}
