<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ApprovalChannel: string implements HasLabel
{
    case Notification = 'notification';
    case Pin = 'pin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Notification => 'Notification',
            self::Pin => 'PIN',
        };
    }
}
