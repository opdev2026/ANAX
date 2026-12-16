<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MarkdownTrigger: string implements HasLabel
{
    case DaysToExpiry = 'days_to_expiry';
    case DaysInStock = 'days_in_stock';

    public function getLabel(): string
    {
        return match ($this) {
            self::DaysToExpiry => 'Days to expiry',
            self::DaysInStock => 'Days in stock',
        };
    }
}
