<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Forward-only count lifecycle. Counting freezes the chosen bins; Posted and Cancelled release them.
 */
enum StockCountState: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Counting = 'counting';
    case Review = 'review';
    case Approved = 'approved';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Scheduled => [self::Counting, self::Cancelled],
            self::Counting => [self::Review, self::Cancelled],
            self::Review => [self::Approved, self::Cancelled],
            self::Approved => [self::Posted, self::Cancelled],
            self::Posted, self::Cancelled => [],
        }, true);
    }

    /** Still open for counting or review, so its bins may be frozen. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Scheduled, self::Counting, self::Review], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Counting => 'Counting',
            self::Review => 'Review',
            self::Approved => 'Approved',
            self::Posted => 'Posted',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled => 'gray',
            self::Counting => 'info',
            self::Review => 'warning',
            self::Approved => 'primary',
            self::Posted => 'success',
            self::Cancelled => 'danger',
        };
    }
}
