<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum ApprovalRuleKey: string implements HasLabel
{
    case DiscountOverLimit = 'discount_over_limit';
    case BelowMinimumPrice = 'below_minimum_price';
    case PriceBelowCost = 'price_below_cost';
    case CreditLimitOverride = 'credit_limit_override';
    case CreditHoldOverride = 'credit_hold_override';
    case RefundOverLimit = 'refund_over_limit';
    case PurchaseOrderOverValue = 'purchase_order_over_value';
    case StockAdjustmentOverValue = 'stock_adjustment_over_value';
    case CountVariance = 'count_variance';
    case LotOverride = 'lot_override';
    case OverReceipt = 'over_receipt';
    case ReceiptWithoutPo = 'receipt_without_po';
    case ShortShelfLifeAcceptance = 'short_shelf_life_acceptance';
    case VoidPaidSale = 'void_paid_sale';
    case RegisterVariance = 'register_variance';
    case ReturnOutsidePolicy = 'return_outside_policy';
    case WriteOff = 'write_off';
    case BadDebtWriteOff = 'bad_debt_write_off';
    case PeriodReopen = 'period_reopen';
    case WholesaleAccountApproval = 'wholesale_account_approval';
    case CreditTermsGrant = 'credit_terms_grant';
    case NrvWritedown = 'nrv_writedown';

    /**
     * The permission a user needs to be an approver for this rule.
     */
    public function permissionName(): string
    {
        return 'approve_'.$this->value;
    }

    /**
     * Rules whose limits are expressed as a percentage rather than money.
     */
    public function usesPercent(): bool
    {
        return $this === self::DiscountOverLimit;
    }

    public function getLabel(): string
    {
        return Str::headline($this->name);
    }
}
