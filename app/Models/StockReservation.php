<?php

namespace App\Models;

use Database\Factories\StockReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Soft allocation of available stock to a demand line (sales order line, transfer line, ...). Active reservations
 * raise the balance's qty_reserved; consuming one turns it into a pick movement.
 */
#[Fillable([
    'reservable_type',
    'reservable_id',
    'product_id',
    'product_variant_id',
    'lot_id',
    'location_id',
    'stock_balance_id',
    'qty',
    'status',
    'created_by',
])]
class StockReservation extends Model
{
    /** @use HasFactory<StockReservationFactory> */
    use HasFactory, SoftDeletes;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_CONSUMED = 'consumed';

    public const string STATUS_RELEASED = 'released';

    /**
     * @return MorphTo<Model, $this>
     */
    public function reservable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<StockBalance, $this>
     */
    public function balance(): BelongsTo
    {
        return $this->belongsTo(StockBalance::class, 'stock_balance_id');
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @param  Builder<StockReservation>  $query
     * @return Builder<StockReservation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
        ];
    }
}
