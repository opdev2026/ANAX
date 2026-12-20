<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WriteDownState: string implements HasColor, HasLabel
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Posted = 'posted';
    case Rejected = 'rejected';

    public function isOpen(): bool
    {
        return $this === self::Proposed;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Proposed => 'Proposed',
            self::Approved => 'Approved',
            self::Posted => 'Posted',
            self::Rejected => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Proposed => 'warning',
            self::Approved, self::Posted => 'success',
            self::Rejected => 'danger',
        };
    }
}
