<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\VendorProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One vendor cost for one product and vendor unit over a date range. A new cost closes the open row instead of
 * overwriting it, so the table is the price history.
 */
#[Fillable([
    'vendor_id',
    'product_id',
    'product_unit_id',
    'vendor_part_number',
    'case_pack_text',
    'cost_cents',
    'effective_from',
    'effective_to',
    'is_preferred',
    'min_order_qty',
    'created_by',
])]
class VendorProduct extends Pivot
{
    /** @use HasFactory<VendorProductFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    public $incrementing = true;

    public $timestamps = true;

    protected $table = 'vendor_products';

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * @return HasMany<VendorPriceBreak, $this>
     */
    public function breaks(): HasMany
    {
        return $this->hasMany(VendorPriceBreak::class, 'vendor_product_id', 'id')->orderBy('min_qty');
    }

    /**
     * Rows whose date range contains the given day.
     *
     * @param  Builder<VendorProduct>  $query
     * @return Builder<VendorProduct>
     */
    public function scopeEffectiveOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(fn (Builder $effective) => $effective
                ->whereNull('effective_to')
                ->orWhereDate('effective_to', '>=', $date->toDateString()));
    }

    /**
     * Cost per base unit (piece). Needs the unit relation loaded.
     */
    protected function costPerBaseUnit(): Attribute
    {
        return Attribute::get(function (): ?float {
            if ($this->cost_cents === null || (float) $this->unit->factor <= 0) {
                return null;
            }

            return round($this->cost_cents / (float) $this->unit->factor, 2);
        });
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
            'cost_cents' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_preferred' => 'boolean',
            'min_order_qty' => 'decimal:4',
        ];
    }
}
