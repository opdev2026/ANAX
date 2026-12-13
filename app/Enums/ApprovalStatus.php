<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ApprovalStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Escalated = 'escalated';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /**
     * Statuses in which a request still waits for a decision.
     *
     * @return array<int, self>
     */
    public static function awaitingDecision(): array
    {
        return [self::Pending, self::Escalated];
    }

    public function isAwaitingDecision(): bool
    {
        return in_array($this, self::awaitingDecision(), true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Escalated => 'Escalated',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Escalated => 'danger',
            self::Cancelled, self::Expired => 'gray',
        };
    }
}
