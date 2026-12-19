<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LotStage: string implements HasColor, HasLabel
{
    case Quarantine = 'quarantine';
    case Available = 'available';
    case ShortDated = 'short_dated';
    case Closeout = 'closeout';
    case Expired = 'expired';
    case WrittenOff = 'written_off';
    case Depleted = 'depleted';

    /**
     * Stages whose stock may be sold (Phase 08 moves lots between stages).
     */
    public function isSellable(): bool
    {
        return in_array($this, [self::Available, self::ShortDated, self::Closeout], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Quarantine => 'Quarantine',
            self::Available => 'Available',
            self::ShortDated => 'Short dated',
            self::Closeout => 'Closeout',
            self::Expired => 'Expired',
            self::WrittenOff => 'Written off',
            self::Depleted => 'Depleted',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::ShortDated, self::Closeout, self::Quarantine => 'warning',
            self::Expired, self::WrittenOff => 'danger',
            self::Depleted => 'gray',
        };
    }
}
