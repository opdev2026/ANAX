<?php

namespace App\Models;

use App\Enums\PutawayTaskStatus;
use Database\Factories\PutawayTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Moves received stock from its receiving location into a storage bin. The suggested bin is a proposal; the bin the
 * warehouse scans at completion is the confirmed one.
 */
#[Fillable([
    'receipt_line_lot_id',
    'source_type',
    'source_id',
    'product_id',
    'lot_id',
    'pallet_id',
    'from_location_id',
    'suggested_location_id',
    'confirmed_location_id',
    'qty_base',
    'status',
    'assigned_to',
    'completed_by',
    'completed_at',
])]
class PutawayTask extends Model
{
    /** @use HasFactory<PutawayTaskFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<ReceiptLineLot, $this>
     */
    public function receiptLineLot(): BelongsTo
    {
        return $this->belongsTo(ReceiptLineLot::class);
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
    public function suggestedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'suggested_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function confirmedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'confirmed_location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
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
            'qty_base' => 'decimal:4',
            'status' => PutawayTaskStatus::class,
            'completed_at' => 'datetime',
        ];
    }
}
