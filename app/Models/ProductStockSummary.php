<?php

namespace App\Models;

use App\Models\Concerns\HidesSensitiveAttributes;
use Database\Factories\ProductStockSummaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Read model per product x variant x warehouse. Rebuilt from stock_balances by RefreshStockSummary after each move,
 * so lists show totals without summing balances per row.
 */
#[Fillable([
    'product_id',
    'product_variant_id',
    'warehouse_id',
    'qty_on_hand',
    'qty_reserved',
    'qty_available',
    'qty_on_order',
    'qty_in_transit',
    'qty_quarantine',
    'qty_damaged',
    'qty_expired',
    'qty_backordered',
    'value_cents',
    'last_movement_at',
    'last_sale_at',
])]
class ProductStockSummary extends Model
{
    /** @use HasFactory<ProductStockSummaryFactory> */
    use HasFactory, HidesSensitiveAttributes, SoftDeletes;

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
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return ['value_cents'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:4',
            'qty_reserved' => 'decimal:4',
            'qty_available' => 'decimal:4',
            'qty_on_order' => 'decimal:4',
            'qty_in_transit' => 'decimal:4',
            'qty_quarantine' => 'decimal:4',
            'qty_damaged' => 'decimal:4',
            'qty_expired' => 'decimal:4',
            'qty_backordered' => 'decimal:4',
            'value_cents' => 'integer',
            'last_movement_at' => 'datetime',
            'last_sale_at' => 'datetime',
        ];
    }
}
