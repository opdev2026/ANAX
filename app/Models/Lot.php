<?php

namespace App\Models;

use App\Enums\LotStage;
use App\Models\Concerns\HidesSensitiveAttributes;
use Carbon\CarbonImmutable;
use Database\Factories\LotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A quantity of one product received together: a vendor lot when the product is lot tracked, an internal lot
 * otherwise. FIFO and FEFO read the lot's received_at and expires_on.
 */
#[Fillable([
    'product_id',
    'product_variant_id',
    'lot_number',
    'is_internal',
    'expires_on',
    'manufactured_on',
    'stage',
    'stage_changed_at',
    'received_at',
    'vendor_id',
    'receipt_line_id',
    'unit_cost_cents',
    'closeout_price_cents',
    'is_sold_as_is',
    'condition_notes',
    'is_on_hold',
    'hold_reason',
])]
class Lot extends Model
{
    /** @use HasFactory<LotFactory> */
    use HasFactory, HidesSensitiveAttributes, LogsActivity, SoftDeletes;

    /** Aging buckets in days to expiry, keyed by name; the label is shown in the UI. */
    public const array AGING_LABELS = [
        'expired' => 'Expired',
        'up_to_30' => '30 days or less',
        'from_31_to_90' => '31 to 90 days',
        'from_91_to_180' => '91 to 180 days',
        'over_180' => 'Over 180 days',
    ];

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
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<StockReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * Receipt lines this lot was received on (a lot can be received more than once).
     *
     * @return HasMany<ReceiptLineLot, $this>
     */
    public function receiptLineLots(): HasMany
    {
        return $this->hasMany(ReceiptLineLot::class)->orderBy('id');
    }

    /**
     * The receipt line that first brought this lot in, resolved through receipt_line_lots.
     *
     * @return HasOneThrough<ReceiptLine, ReceiptLineLot, $this>
     */
    public function receiptLine(): HasOneThrough
    {
        return $this->hasOneThrough(ReceiptLine::class, ReceiptLineLot::class, 'lot_id', 'id', 'id', 'receipt_line_id');
    }

    /**
     * Whole days until expiry (negative once expired), or null when the lot has no expiry date.
     */
    protected function daysToExpiry(): Attribute
    {
        return Attribute::get(function (): ?int {
            if ($this->expires_on === null) {
                return null;
            }

            return (int) CarbonImmutable::now()->startOfDay()->diffInDays($this->expires_on->startOfDay(), false);
        });
    }

    /**
     * The aging bucket key (see AGING_LABELS), or null when the lot has no expiry date.
     */
    protected function agingBucket(): Attribute
    {
        return Attribute::get(function (): ?string {
            $days = $this->days_to_expiry;

            return match (true) {
                $days === null => null,
                $days < 0 => 'expired',
                $days <= 30 => 'up_to_30',
                $days <= 90 => 'from_31_to_90',
                $days <= 180 => 'from_91_to_180',
                default => 'over_180',
            };
        });
    }

    /**
     * Sellable stage, not on hold and not past its expiry date.
     */
    protected function isSellable(): Attribute
    {
        return Attribute::get(fn (): bool => $this->stage?->isSellable() === true
            && ! $this->is_on_hold
            && ($this->expires_on === null || $this->expires_on->gte(CarbonImmutable::now()->startOfDay())));
    }

    /**
     * Lots that may be sold: sellable stage, not on hold, not expired.
     *
     * @param  Builder<Lot>  $query
     * @return Builder<Lot>
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query
            ->whereIn('stage', [LotStage::Available->value, LotStage::ShortDated->value, LotStage::Closeout->value])
            ->where(fn (Builder $notOnHold) => $notOnHold->whereNull('is_on_hold')->orWhere('is_on_hold', false))
            ->where(fn (Builder $notExpired) => $notExpired
                ->whereNull('expires_on')
                ->orWhereDate('expires_on', '>=', CarbonImmutable::now()->toDateString()));
    }

    /**
     * First expiring first out: earliest expiry first, lots without an expiry last, then oldest receipt.
     *
     * @param  Builder<Lot>  $query
     * @return Builder<Lot>
     */
    public function scopeFefo(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('received_at')
            ->orderBy('id');
    }

    /**
     * First in first out: oldest receipt first.
     *
     * @param  Builder<Lot>  $query
     * @return Builder<Lot>
     */
    public function scopeFifo(Builder $query): Builder
    {
        return $query->orderBy('received_at')->orderBy('id');
    }

    /**
     * @param  Builder<Lot>  $query
     * @return Builder<Lot>
     */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', CarbonImmutable::now()->addDays($days)->toDateString());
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
            'stage' => LotStage::class,
            'is_internal' => 'boolean',
            'expires_on' => 'date',
            'manufactured_on' => 'date',
            'stage_changed_at' => 'datetime',
            'received_at' => 'datetime',
            'unit_cost_cents' => 'integer',
            'closeout_price_cents' => 'integer',
            'is_sold_as_is' => 'boolean',
            'is_on_hold' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return ['unit_cost_cents', 'closeout_price_cents'];
    }
}
