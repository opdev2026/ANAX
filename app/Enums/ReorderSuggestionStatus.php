<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReorderSuggestionStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Converted = 'converted';
    case Dismissed = 'dismissed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Converted => 'Converted',
            self::Dismissed => 'Dismissed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Converted => 'success',
            self::Dismissed => 'gray',
        };
    }
}
