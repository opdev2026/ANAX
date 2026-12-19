<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Nothing moves until an adjustment is Approved. Posted is the only state that has touched stock.
 */
enum AdjustmentState: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Posted = 'posted';
    case Rejected = 'rejected';

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::PendingApproval],
            self::PendingApproval => [self::Approved, self::Rejected],
            self::Approved => [self::Posted],
            self::Posted, self::Rejected => [],
        }, true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Pending approval',
            self::Approved => 'Approved',
            self::Posted => 'Posted',
            self::Rejected => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PendingApproval => 'warning',
            self::Approved => 'primary',
            self::Posted => 'success',
            self::Rejected => 'danger',
        };
    }
}
