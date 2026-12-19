<?php

namespace App\Models;

use App\Enums\CountLineStatus;
use Database\Factories\StockCountLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One bin x product x lot x pallet of a count. expected_qty is hidden from every serialised form: counters must never
 * see it, so it is kept out of Livewire state and rendered output as well.
 */
#[Fillable([
    'stock_count_id',
    'location_id',
    'product_id',
    'product_variant_id',
    'lot_id',
    'pallet_id',
    'expected_qty',
    'counted_qty',
    'counted_by',
    'counted_at',
    'recount_qty',
    'recounted_by',
    'recounted_at',
    'recount_assigned_to',
    'final_qty',
    'variance_qty',
    'unit_cost_cents',
    'variance_value_cents',
    'reason_code_id',
    'status',
    'is_unexpected',
])]
#[Hidden(['expected_qty', 'variance_qty', 'variance_value_cents'])]
class StockCountLine extends Model
{
    /** @use HasFactory<StockCountLineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<StockCount, $this>
     */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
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
     * @return BelongsTo<Pallet, $this>
     */
    public function pallet(): BelongsTo
    {
        return $this->belongsTo(Pallet::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recounter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recounted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recountAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recount_assigned_to');
    }

    /**
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CountLineStatus::class,
            'expected_qty' => 'decimal:4',
            'counted_qty' => 'decimal:4',
            'recount_qty' => 'decimal:4',
            'final_qty' => 'decimal:4',
            'variance_qty' => 'decimal:4',
            'counted_at' => 'datetime',
            'recounted_at' => 'datetime',
            'is_unexpected' => 'boolean',
            'unit_cost_cents' => 'integer',
            'variance_value_cents' => 'integer',
        ];
    }
}
