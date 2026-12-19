<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CostingMethod: string implements HasLabel
{
    case WeightedAverage = 'weighted_average';
    case Fifo = 'fifo';

    public function getLabel(): string
    {
        return match ($this) {
            self::WeightedAverage => 'Weighted average',
            self::Fifo => 'FIFO (first in, first out)',
        };
    }
}
