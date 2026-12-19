<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AbcClass: string implements HasLabel
{
    case A = 'a';
    case B = 'b';
    case C = 'c';

    /** Months between cycle counts for this class: A monthly, B quarterly, C twice a year. */
    public function countIntervalMonths(): int
    {
        return match ($this) {
            self::A => 1,
            self::B => 3,
            self::C => 6,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::A => 'A',
            self::B => 'B',
            self::C => 'C',
        };
    }
}
