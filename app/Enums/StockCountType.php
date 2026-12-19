<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockCountType: string implements HasLabel
{
    case Full = 'full';
    case Cycle = 'cycle';
    case Opening = 'opening';
    case Spot = 'spot';

    /** An opening count starts from zero: every counted quantity becomes an opening balance (Phase 18 go-live). */
    public function startsFromZero(): bool
    {
        return $this === self::Opening;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Full => 'Full',
            self::Cycle => 'Cycle',
            self::Opening => 'Opening',
            self::Spot => 'Spot',
        };
    }
}
