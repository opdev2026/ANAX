<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UserStatus: string implements HasColor, HasLabel
{
    case Invited = 'invited';
    case Active = 'active';
    case Deactivated = 'deactivated';

    public function getLabel(): string
    {
        return match ($this) {
            self::Invited => 'Invited',
            self::Active => 'Active',
            self::Deactivated => 'Deactivated',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Invited => 'info',
            self::Active => 'success',
            self::Deactivated => 'danger',
        };
    }
}
