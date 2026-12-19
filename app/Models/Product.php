<?php

namespace App\Models;

use App\Enums\PriceApprovalStatus;
use App\Enums\PriceListType;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\UnitCode;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HidesSensitiveAttributes;
use App\Models\Concerns\TracksUserstamps;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'sku',
    'name',
    'slug',
    'description',
    'brand_id',
    'category_id',
    'tax_category_id',
    'type',
    'status',
    'is_lot_tracked',
    'is_expiry_tracked',
    'min_shelf_life_days',
    'has_variants',
    'is_sold_as_is',
    'is_returnable',
    'is_web_enabled',
    'is_kit',
    'standard_cost_cents',
    'average_cost_cents',
    'last_cost_cents',
    'min_price_cents',
    'min_margin_percent',
    'reorder_point_qty',
    'max_stock_qty',
    'default_location_id',
    'storage_notes',
    'weight_lb',
    'length_in',
    'width_in',
    'height_in',
    'vendor_part_number',
    'hs_code',
    'country_of_origin',
    'legacy_fishbowl_id',
    'activated_at',
    'created_by',
    'updated_by',
])]
class Product extends Model implements HasMedia
{
    /** @use HasFactory<ProductFactory> */
    use HasApprovals, HasFactory, HidesSensitiveAttributes, InteractsWithMedia, LogsActivity, SoftDeletes, TracksUserstamps;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<TaxCategory, $this>
     */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('id');
    }

    /**
     * The piece unit: the unit of measure flagged as base (factor 1).
     *
     * @return HasOne<ProductUnit, $this>
     */
    public function baseUnit(): HasOne
    {
        return $this->hasOne(ProductUnit::class)->whereRelation('unitOfMeasure', 'is_base', true);
    }

    /**
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasMany<VariantAttribute, $this>
     */
    public function variantAttributes(): HasMany
    {
        return $this->hasMany(VariantAttribute::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @return HasMany<MarkdownRule, $this>
     */
    public function markdownRules(): HasMany
    {
        return $this->hasMany(MarkdownRule::class);
    }

    /**
     * @return HasMany<ProductStockSummary, $this>
     */
    public function stockSummaries(): HasMany
    {
        return $this->hasMany(ProductStockSummary::class);
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    /**
     * @return HasMany<Lot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class)->orderByDesc('received_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    /**
     * Bill of components when this product is a kit (Phase 07).
     *
     * @return HasMany<KitComponent, $this>
     */
    public function kitComponents(): HasMany
    {
        return $this->hasMany(KitComponent::class, 'kit_product_id');
    }

    /**
     * Kits this product is a component of.
     *
     * @return HasMany<KitComponent, $this>
     */
    public function usedInKits(): HasMany
    {
        return $this->hasMany(KitComponent::class, 'component_product_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function defaultLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'default_location_id');
    }

    /**
     * Total available-to-sell quantity across warehouses, as one subquery column named available_stock_qty.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeWithAvailableStock(Builder $query): Builder
    {
        return $query->withSum('stockSummaries as available_stock_qty', 'qty_available');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images');
        $this->addMediaCollection('documents');
    }

    /**
     * Returns the unit of the given kind (piece, carton, ...) or null when the product does not sell it.
     */
    public function unitFor(UnitCode $code): ?ProductUnit
    {
        return $this->units()
            ->whereHas('unitOfMeasure', fn (Builder $unitOfMeasure) => $unitOfMeasure->where('code', $code->value))
            ->first();
    }

    /**
     * Converts a quantity expressed in the given unit into base units (pieces).
     */
    public function convertToBase(ProductUnit $unit, float|string $quantity): float
    {
        return round((float) $quantity * (float) $unit->factor, 4);
    }

    /**
     * Activation checks (spec 2.1 step 6). Returns human-readable items still missing; empty means ready.
     *
     * @return list<string>
     */
    public function missingActivationRequirements(): array
    {
        $missing = [];
        $baseUnit = $this->baseUnit()->first();

        if ($baseUnit === null) {
            $missing[] = 'Base unit (piece)';
        }

        if (! $this->units()->where('can_sell', true)->exists()) {
            $missing[] = 'At least one sellable unit';
        }

        if ($baseUnit === null || ! $this->barcodes()->where('product_unit_id', $baseUnit->getKey())->exists()) {
            $missing[] = 'Barcode on the base unit';
        }

        if ($this->standard_cost_cents === null && $this->last_cost_cents === null) {
            $missing[] = 'Cost';
        }

        if (! $this->priceListItems()->approved()->effectiveOn(now())->exists()) {
            $missing[] = 'At least one active price';
        }

        return $missing;
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::Active->value);
    }

    /**
     * Active products with at least one unit that can be sold.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->active()->whereHas('units', fn (Builder $units) => $units->where('can_sell', true));
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeCloseout(Builder $query): Builder
    {
        return $query->where('type', ProductType::Closeout->value);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeWebEnabled(Builder $query): Builder
    {
        return $query->where('is_web_enabled', true);
    }

    /**
     * Matches SKU, name or any barcode.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $match) => $match
            ->where('sku', 'like', $like)
            ->orWhere('name', 'like', $like)
            ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', $term)));
    }

    /**
     * One column, one subquery: the current approved Retail price of the default sale unit (or the base unit when
     * no default is set). Used by the product table so the list never resolves prices per row.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeWithRetailPrice(Builder $query): Builder
    {
        $today = now()->toDateString();

        $retailPrice = PriceListItem::query()
            ->select('price_list_items.price_cents')
            ->join('price_lists', 'price_lists.id', '=', 'price_list_items.price_list_id')
            ->whereColumn('price_list_items.product_id', 'products.id')
            ->where('price_lists.type', PriceListType::Retail->value)
            ->whereNull('price_lists.customer_id')
            ->where('price_lists.is_active', true)
            ->whereNull('price_lists.deleted_at')
            ->whereNull('price_list_items.product_variant_id')
            ->where('price_list_items.approval_status', PriceApprovalStatus::Approved->value)
            ->where('price_list_items.effective_from', '<=', $today)
            ->where(fn (Builder $effective) => $effective
                ->whereNull('price_list_items.effective_to')
                ->orWhere('price_list_items.effective_to', '>=', $today))
            ->whereRaw(
                'price_list_items.product_unit_id = COALESCE(
                    (select pu.id from product_units pu where pu.product_id = products.id and pu.is_default_sale = 1 and pu.deleted_at is null limit 1),
                    (select pu2.id from product_units pu2 join unit_of_measures u on u.id = pu2.unit_of_measure_id where pu2.product_id = products.id and u.is_base = 1 and pu2.deleted_at is null limit 1)
                )'
            )
            ->orderByDesc('price_list_items.effective_from')
            ->orderByDesc('price_list_items.id')
            ->limit(1);

        return $query->select('products.*')->addSelect(['retail_price_cents' => $retailPrice]);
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
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'is_lot_tracked' => 'boolean',
            'is_expiry_tracked' => 'boolean',
            'min_shelf_life_days' => 'integer',
            'has_variants' => 'boolean',
            'is_sold_as_is' => 'boolean',
            'is_returnable' => 'boolean',
            'is_web_enabled' => 'boolean',
            'is_kit' => 'boolean',
            'standard_cost_cents' => 'integer',
            'average_cost_cents' => 'integer',
            'last_cost_cents' => 'integer',
            'min_price_cents' => 'integer',
            'min_margin_percent' => 'decimal:4',
            'reorder_point_qty' => 'decimal:4',
            'max_stock_qty' => 'decimal:4',
            'weight_lb' => 'decimal:4',
            'length_in' => 'decimal:2',
            'width_in' => 'decimal:2',
            'height_in' => 'decimal:2',
            'activated_at' => 'datetime',
        ];
    }
}
