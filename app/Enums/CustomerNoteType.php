<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Phase 14 adds promise_to_pay.
 */
enum CustomerNoteType: string implements HasLabel
{
    case Note = 'note';
    case Call = 'call';

    public function getLabel(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Call => 'Call',
        };
    }
}
