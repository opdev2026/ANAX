<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * A receipt is a draft while it is being scanned, becomes confirmed once stock has moved, and can be voided only
 * while nothing from it has moved further (Phase 06 §6, VoidReceipt).
 */
enum ReceiptState: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Voided = 'voided';

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Confirmed => 'Confirmed',
            self::Voided => 'Voided',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Confirmed => 'success',
            self::Voided => 'danger',
        };
    }
}
