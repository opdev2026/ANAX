<?php

namespace App\Models;

use App\Enums\AllocationBasis;
use App\Enums\LandedCostAllocationType;
use Database\Factories\LandedCostAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A slice of a landed charge carried by one receipt line. Estimates come from the PO at receipt; actual rows replace
 * them when Phase 14 bills arrive (LandedCostService::applyActualLandedCost). Superseded rows are kept for audit.
 */
#[Fillable([
    'receipt_id',
    'receipt_line_id',
    'purchase_order_charge_id',
    'vendor_bill_line_id',
    'type',
    'basis',
    'amount_cents',
    'per_base_unit_cents',
    'is_superseded',
    'cogs_adjustment_cents',
    'inventory_adjustment_cents',
])]
class LandedCostAllocation extends Model
{
    /** @use HasFactory<LandedCostAllocationFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<ReceiptLine, $this>
     */
    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(ReceiptLine::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderCharge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderCharge::class, 'purchase_order_charge_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LandedCostAllocationType::class,
            'basis' => AllocationBasis::class,
            'amount_cents' => 'integer',
            'per_base_unit_cents' => 'integer',
            'is_superseded' => 'boolean',
            'cogs_adjustment_cents' => 'integer',
            'inventory_adjustment_cents' => 'integer',
        ];
    }
}
