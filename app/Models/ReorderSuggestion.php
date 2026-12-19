<?php

namespace App\Models;

use App\Enums\ReorderSuggestionStatus;
use Database\Factories\ReorderSuggestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One line of the daily reorder list: a product (or variant) in one warehouse that has reached its reorder point.
 */
#[Fillable([
    'product_id',
    'product_variant_id',
    'warehouse_id',
    'vendor_id',
    'qty_available',
    'qty_on_order',
    'qty_backordered',
    'reorder_point',
    'avg_daily_sales',
    'suggested_qty_base',
    'suggested_unit_id',
    'suggested_uom_qty',
    'status',
    'purchase_order_id',
    'generated_on',
])]
class ReorderSuggestion extends Model
{
    /** @use HasFactory<ReorderSuggestionFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function suggestedUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'suggested_unit_id');
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @param  Builder<ReorderSuggestion>  $query
     * @return Builder<ReorderSuggestion>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', ReorderSuggestionStatus::Open->value);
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
            'status' => ReorderSuggestionStatus::class,
            'qty_available' => 'decimal:4',
            'qty_on_order' => 'decimal:4',
            'qty_backordered' => 'decimal:4',
            'reorder_point' => 'decimal:4',
            'avg_daily_sales' => 'decimal:4',
            'suggested_qty_base' => 'decimal:4',
            'suggested_uom_qty' => 'decimal:4',
            'generated_on' => 'date',
        ];
    }
}
