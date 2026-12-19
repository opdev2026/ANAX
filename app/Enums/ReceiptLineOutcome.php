<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * What happened to a receipt line's goods when the receipt was confirmed or an approval was decided.
 */
enum ReceiptLineOutcome: string implements HasColor, HasLabel
{
    case Accepted = 'accepted';
    case Quarantined = 'quarantined';
    case Damaged = 'damaged';
    case Rejected = 'rejected';
    case SetAside = 'set_aside';

    public function getLabel(): string
    {
        return match ($this) {
            self::Accepted => 'Accepted',
            self::Quarantined => 'Quarantined',
            self::Damaged => 'Damaged',
            self::Rejected => 'Rejected',
            self::SetAside => 'Set aside',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Accepted => 'success',
            self::Quarantined, self::SetAside => 'warning',
            self::Damaged, self::Rejected => 'danger',
        };
    }
}
