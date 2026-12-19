<?php

namespace App\Models;

use App\Enums\ReceiptLineOutcome;
use App\Models\Concerns\HasApprovals;
use Database\Factories\ReceiptLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One product line of a receipt. Quantities are kept in the ordered unit (uom_qty) and in pieces (qty_base). A line
 * with no purchase order line is unplanned and waits for an over-receipt approval.
 */
#[Fillable([
    'receipt_id',
    'purchase_order_line_id',
    'product_id',
    'product_variant_id',
    'product_unit_id',
    'uom_qty',
    'qty_base',
    'qty_damaged_base',
    'unit_cost_cents',
    'is_unplanned',
    'over_receipt_base',
    'outcome',
    'discrepancy_note',
])]
class ReceiptLine extends Model
{
    /** @use HasFactory<ReceiptLineFactory> */
    use HasApprovals, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderLine, $this>
     */
    public function purchaseOrderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * @return HasMany<ReceiptLineLot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(ReceiptLineLot::class)->orderBy('id');
    }

    /**
     * @return HasMany<LandedCostAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class)->orderBy('id');
    }

    /**
     * Unit cost per base unit including the landed charges still in force. Needs allocations loaded.
     */
    protected function landedUnitCostCents(): Attribute
    {
        return Attribute::get(function (): int {
            $allocated = (int) $this->allocations->where('is_superseded', false)->sum('amount_cents');
            $qty = (float) $this->qty_base;

            return $qty > 0
                ? (int) $this->unit_cost_cents + (int) round($allocated / $qty)
                : (int) $this->unit_cost_cents;
        });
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
            'uom_qty' => 'decimal:4',
            'qty_base' => 'decimal:4',
            'qty_damaged_base' => 'decimal:4',
            'unit_cost_cents' => 'integer',
            'is_unplanned' => 'boolean',
            'over_receipt_base' => 'decimal:4',
            'outcome' => ReceiptLineOutcome::class,
        ];
    }
}
