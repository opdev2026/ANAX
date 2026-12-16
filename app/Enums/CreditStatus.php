<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Maintained by the receivables module (Phase 14); Phase 03 stores and displays it.
 */
enum CreditStatus: string implements HasColor, HasLabel
{
    case Ok = 'ok';
    case CreditHold = 'credit_hold';
    case OverLimit = 'over_limit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::CreditHold => 'Credit hold',
            self::OverLimit => 'Over limit',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::CreditHold => 'danger',
            self::OverLimit => 'warning',
        };
    }
}
