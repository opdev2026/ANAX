<?php

namespace App\Models;

use App\Enums\AdjustmentState;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\StockAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A manual change to on-hand stock. Nothing moves until it is approved and posted.
 */
#[Fillable([
    'number',
    'warehouse_id',
    'state',
    'reason_code_id',
    'notes',
    'total_value_cents',
    'requested_by',
    'approved_by',
    'approved_at',
    'posted_at',
    'stock_count_id',
    'created_by',
])]
class StockAdjustment extends Model implements HasMedia
{
    /** @use HasFactory<StockAdjustmentFactory> */
    use HasApprovals, HasDocumentNumber, HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected static string $documentType = 'stock_adjustment';

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<StockAdjustmentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class);
    }

    /**
     * @return BelongsTo<StockCount, $this>
     */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Ledger rows this adjustment posted (source = this adjustment).
     *
     * @return MorphMany<StockMovement, $this>
     */
    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos');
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
            'state' => AdjustmentState::class,
            'total_value_cents' => 'integer',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }
}
