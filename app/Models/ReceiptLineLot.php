<?php

namespace App\Models;

use App\Models\Concerns\HasApprovals;
use Database\Factories\ReceiptLineLotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One lot (vendor lot number and expiry) of a receipt line. A line may be split across several of these. The
 * shelf-life acceptance decision is an approval on this row.
 */
#[Fillable([
    'receipt_line_id',
    'lot_id',
    'lot_number',
    'expires_on',
    'qty_base',
    'pallet_id',
    'shelf_life_days',
    'is_below_min_shelf_life',
    'location_id',
])]
class ReceiptLineLot extends Model
{
    /** @use HasFactory<ReceiptLineLotFactory> */
    use HasApprovals, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<ReceiptLine, $this>
     */
    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(ReceiptLine::class);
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
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return HasOne<PutawayTask, $this>
     */
    public function putawayTask(): HasOne
    {
        return $this->hasOne(PutawayTask::class)->latestOfMany();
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
            'expires_on' => 'date',
            'qty_base' => 'decimal:4',
            'shelf_life_days' => 'integer',
            'is_below_min_shelf_life' => 'boolean',
        ];
    }
}
