<?php

namespace App\Models;

use App\Enums\PriceApprovalStatus;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\TracksUserstamps;
use Database\Factories\PriceListItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'price_list_id',
    'product_id',
    'product_variant_id',
    'product_unit_id',
    'price_cents',
    'effective_from',
    'effective_to',
    'approval_status',
    'created_by',
])]
class PriceListItem extends Model
{
    /** @use HasFactory<PriceListItemFactory> */
    use HasApprovals, HasFactory, LogsActivity, SoftDeletes, TracksUserstamps;

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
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
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * @return HasMany<PriceBreak, $this>
     */
    public function breaks(): HasMany
    {
        return $this->hasMany(PriceBreak::class)->orderBy('min_qty');
    }

    /**
     * Rows that PriceResolver may use: approved only.
     *
     * @param  Builder<PriceListItem>  $query
     * @return Builder<PriceListItem>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('approval_status', PriceApprovalStatus::Approved->value);
    }

    /**
     * Rows in force on the given date. A null effective_to means open-ended.
     *
     * @param  Builder<PriceListItem>  $query
     * @return Builder<PriceListItem>
     */
    public function scopeEffectiveOn(Builder $query, Carbon|\DateTimeInterface $date): Builder
    {
        $day = Carbon::instance($date)->toDateString();

        return $query
            ->where('effective_from', '<=', $day)
            ->where(fn (Builder $open) => $open->whereNull('effective_to')->orWhere('effective_to', '>=', $day));
    }

    /**
     * Current (open-ended) rows, used when a new price closes the previous one.
     *
     * @param  Builder<PriceListItem>  $query
     * @return Builder<PriceListItem>
     */
    public function scopeOpenEnded(Builder $query): Builder
    {
        return $query->whereNull('effective_to');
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
            'price_cents' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'approval_status' => PriceApprovalStatus::class,
        ];
    }
}
