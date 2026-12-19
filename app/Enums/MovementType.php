<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum MovementType: string implements HasLabel
{
    case Receipt = 'receipt';
    case PutAway = 'put_away';
    case Transfer = 'transfer';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Pick = 'pick';
    case Shipment = 'shipment';
    case PosSale = 'pos_sale';
    case CustomerReturn = 'customer_return';
    case VendorReturn = 'vendor_return';
    case Adjustment = 'adjustment';
    case CountAdjustment = 'count_adjustment';
    case StatusChange = 'status_change';
    case UnitBreak = 'unit_break';
    case Repack = 'repack';
    case KitBuild = 'kit_build';
    case KitBreak = 'kit_break';
    case Disposal = 'disposal';
    case Sample = 'sample';
    case Donation = 'donation';
    case InternalUse = 'internal_use';
    case OpeningBalance = 'opening_balance';
    case Reversal = 'reversal';

    public function getLabel(): string
    {
        return Str::headline($this->name);
    }
}
