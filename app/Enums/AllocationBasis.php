<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How an expected landed-cost charge is spread over the PO lines.
 */
enum AllocationBasis: string implements HasLabel
{
    case Value = 'value';
    case Quantity = 'quantity';
    case Weight = 'weight';

    public function getLabel(): string
    {
        return match ($this) {
            self::Value => 'By value',
            self::Quantity => 'By quantity',
            self::Weight => 'By weight',
        };
    }
}
