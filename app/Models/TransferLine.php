<?php

namespace App\Models;

use Database\Factories\TransferLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'transfer_id',
    'product_id',
    'product_variant_id',
    'lot_id',
    'pallet_id',
    'from_location_id',
    'to_location_id',
    'qty_sent',
    'qty_received',
    'variance_qty',
    'variance_reason_code_id',
])]
class TransferLine extends Model
{
    /** @use HasFactory<TransferLineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /**
     * @return BelongsTo<ReasonCode, $this>
     */
    public function varianceReasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'variance_reason_code_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_sent' => 'decimal:4',
            'qty_received' => 'decimal:4',
            'variance_qty' => 'decimal:4',
        ];
    }
}
