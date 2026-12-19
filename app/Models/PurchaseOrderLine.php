<?php

namespace App\Models;

use Database\Factories\PurchaseOrderLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One product line of a purchase order. Quantities are stored both in the ordered unit (uom_qty) and in pieces
 * (qty_base). Costs are per ordered unit; unitCostPerBase needs the unit relation loaded.
 */
#[Fillable([
    'purchase_order_id',
    'line_no',
    'product_id',
    'product_variant_id',
    'product_unit_id',
    'vendor_part_number',
    'uom_qty',
    'qty_base',
    'unit_cost_cents',
    'line_total_cents',
    'last_cost_cents',
    'cost_increase_percent',
    'qty_received_base',
    'qty_billed_base',
    'qty_cancelled_base',
    'expected_expires_on',
    'condition',
    'planned_price_cents',
    'expected_margin_percent',
    'remaining_shelf_life_days',
    'notes',
])]
class PurchaseOrderLine extends Model
{
    /** @use HasFactory<PurchaseOrderLineFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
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
     * Pieces still expected from the vendor.
     */
    protected function qtyOpenBase(): Attribute
    {
        return Attribute::get(fn (): float => max(0.0, round((float) $this->qty_base - (float) $this->qty_received_base - (float) $this->qty_cancelled_base, 4)));
    }

    /**
     * Cost of one piece. Needs the unit relation loaded.
     */
    protected function unitCostPerBase(): Attribute
    {
        return Attribute::get(function (): ?float {
            $factor = (float) $this->unit?->factor;

            if ($this->unit_cost_cents === null || $factor <= 0) {
                return null;
            }

            return round($this->unit_cost_cents / $factor, 4);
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
            'line_no' => 'integer',
            'uom_qty' => 'decimal:4',
            'qty_base' => 'decimal:4',
            'unit_cost_cents' => 'integer',
            'line_total_cents' => 'integer',
            'last_cost_cents' => 'integer',
            'cost_increase_percent' => 'decimal:4',
            'qty_received_base' => 'decimal:4',
            'qty_billed_base' => 'decimal:4',
            'qty_cancelled_base' => 'decimal:4',
            'expected_expires_on' => 'date',
            'planned_price_cents' => 'integer',
            'expected_margin_percent' => 'decimal:4',
            'remaining_shelf_life_days' => 'integer',
        ];
    }
}
