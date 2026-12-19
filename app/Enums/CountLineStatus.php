<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CountLineStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Counted = 'counted';
    case Recount = 'recount';
    case Final = 'final';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Counted => 'Counted',
            self::Recount => 'Recount',
            self::Final => 'Final',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Counted => 'info',
            self::Recount => 'warning',
            self::Final => 'success',
        };
    }
}
