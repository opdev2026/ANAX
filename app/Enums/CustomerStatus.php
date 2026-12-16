<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerStatus: string implements HasColor, HasLabel
{
    case PendingApproval = 'pending_approval';
    case Active = 'active';
    case Rejected = 'rejected';
    case OnHold = 'on_hold';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingApproval => 'Pending approval',
            self::Active => 'Active',
            self::Rejected => 'Rejected',
            self::OnHold => 'On hold',
            self::Inactive => 'Inactive',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingApproval => 'warning',
            self::Active => 'success',
            self::Rejected => 'danger',
            self::OnHold => 'warning',
            self::Inactive => 'gray',
        };
    }
}
