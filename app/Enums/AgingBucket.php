<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a lot sits on the expiry aging scale, by whole days to expiry.
 */
enum AgingBucket: string implements HasLabel
{
    case Over180 = 'over_180';
    case From91To180 = 'from_91_to_180';
    case From31To90 = 'from_31_to_90';
    case UpTo30 = 'up_to_30';
    case Expired = 'expired';
    case NoExpiry = 'no_expiry';

    public static function fromDays(?int $daysToExpiry): self
    {
        return match (true) {
            $daysToExpiry === null => self::NoExpiry,
            $daysToExpiry < 0 => self::Expired,
            $daysToExpiry <= 30 => self::UpTo30,
            $daysToExpiry <= 90 => self::From31To90,
            $daysToExpiry <= 180 => self::From91To180,
            default => self::Over180,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Over180 => 'Over 180 days',
            self::From91To180 => '91 to 180 days',
            self::From31To90 => '31 to 90 days',
            self::UpTo30 => '30 days or less',
            self::Expired => 'Expired',
            self::NoExpiry => 'No expiry',
        };
    }
}
