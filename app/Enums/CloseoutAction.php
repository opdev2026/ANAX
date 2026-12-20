<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The decision a manager takes on one closeout review line.
 */
enum CloseoutAction: string implements HasLabel
{
    case KeepPrice = 'keep_price';
    case Markdown = 'markdown';
    case MoveToCloseout = 'move_to_closeout';
    case Bundle = 'bundle';
    case OfferToCustomers = 'offer_to_customers';
    case ReturnToVendor = 'return_to_vendor';
    case Donate = 'donate';
    case Destroy = 'destroy';

    public function getLabel(): string
    {
        return match ($this) {
            self::KeepPrice => 'Keep price',
            self::Markdown => 'Apply markdown',
            self::MoveToCloseout => 'Move to closeout',
            self::Bundle => 'Bundle into kit',
            self::OfferToCustomers => 'Offer to customers',
            self::ReturnToVendor => 'Return to vendor',
            self::Donate => 'Donate',
            self::Destroy => 'Destroy',
        };
    }
}
