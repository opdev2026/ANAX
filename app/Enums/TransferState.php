<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TransferState: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::InTransit, self::Completed, self::Cancelled],
            self::InTransit => [self::Received, self::Cancelled],
            self::Received => [self::Completed],
            self::Completed, self::Cancelled => [],
        }, true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InTransit => 'In transit',
            self::Received => 'Received',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InTransit => 'info',
            self::Received => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
