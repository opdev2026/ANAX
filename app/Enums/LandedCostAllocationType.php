<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Estimate: PO charges spread at receipt. Actual: vendor bills (Phase 14) that replaced the estimate.
 */
enum LandedCostAllocationType: string implements HasLabel
{
    case Estimate = 'estimate';
    case Actual = 'actual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Estimate => 'Estimate',
            self::Actual => 'Actual',
        };
    }
}
