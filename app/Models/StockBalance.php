<?php

namespace App\Models;

use App\Enums\StockStatus;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Quantity of one product x variant x lot x location x status (x pallet). Changed only by InventoryService, under
 * a row lock. Balances are never deleted: a zero balance stays so the unique key keeps its position.
 */
#[Fillable([
    'product_id',
    'product_variant_id',
    'lot_id',
    'location_id',
    'warehouse_id',
    'pallet_id',
    'status',
    'qty_on_hand',
    'qty_reserved',
])]
class StockBalance extends Model
{
    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory, SoftDeletes;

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
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Pallet, $this>
     */
    public function pallet(): BelongsTo
    {
        return $this->belongsTo(Pallet::class);
    }

    /**
     * @return HasMany<StockReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * On hand minus reserved, for available stock only. Other statuses are never promised to anyone.
     */
    protected function qtyAvailable(): Attribute
    {
        return Attribute::get(function (): float {
            if ($this->status !== StockStatus::Available) {
                return 0.0;
            }

            return round((float) $this->qty_on_hand - (float) $this->qty_reserved, 4);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StockStatus::class,
            'qty_on_hand' => 'decimal:4',
            'qty_reserved' => 'decimal:4',
        ];
    }
}
