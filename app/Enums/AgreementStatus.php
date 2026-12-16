<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AgreementStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Terminated = 'terminated';

    /**
     * Agreements that still allow buying and selling (an expiring agreement is still in force).
     */
    public function isInForce(): bool
    {
        return in_array($this, [self::Active, self::Expiring], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Active => 'Active',
            self::Expiring => 'Expiring',
            self::Expired => 'Expired',
            self::Terminated => 'Terminated',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Active => 'success',
            self::Expiring => 'warning',
            self::Expired, self::Terminated => 'danger',
        };
    }
}
