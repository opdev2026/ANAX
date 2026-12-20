<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RecallState: string implements HasColor, HasLabel
{
    case Open = 'open';
    case OnHold = 'on_hold';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::OnHold => 'On hold',
            self::Closed => 'Closed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::OnHold => 'danger',
            self::Closed => 'gray',
        };
    }
}
