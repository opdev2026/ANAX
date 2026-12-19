<?php

namespace App\Models;

use App\Enums\LocationType;
use App\Enums\StockStatus;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'warehouse_id',
    'zone_id',
    'code',
    'barcode',
    'type',
    'aisle',
    'rack',
    'level',
    'bin',
    'pick_sequence',
    'is_pick_face',
    'fixed_product_id',
    'min_qty',
    'max_qty',
    'capacity_pallets',
    'capacity_cuft',
    'max_weight_lb',
    'allowed_status',
    'is_system',
    'is_frozen',
    'is_active',
])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Location $location): void {
            if (blank($location->barcode)) {
                $warehouseCode = Warehouse::query()->whereKey($location->warehouse_id)->value('code');
                $location->barcode = strtoupper($warehouseCode.'-'.$location->code);
            }
        });
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function fixedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'fixed_product_id');
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    /**
     * @return HasMany<Pallet, $this>
     */
    public function pallets(): HasMany
    {
        return $this->hasMany(Pallet::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movementsIn(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'to_location_id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movementsOut(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'from_location_id');
    }

    /**
     * Whether stock of this status may be placed here. On-hold stock may sit anywhere; other statuses need the
     * location to accept them.
     */
    public function acceptsStatus(StockStatus $status): bool
    {
        return $status === StockStatus::OnHold || $this->allowed_status === $status;
    }

    /**
     * Storage, pick, bulk and counter locations that are active and not frozen, accepting available stock.
     *
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query
            ->whereIn('type', array_map(fn (LocationType $type): string => $type->value, LocationType::sellable()))
            ->where('allowed_status', StockStatus::Available->value)
            ->where('is_active', true)
            ->where('is_frozen', false);
    }

    /**
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopePickable(Builder $query): Builder
    {
        return $query->where('is_pick_face', true)->where('is_active', true)->orderBy('pick_sequence');
    }

    /**
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopeOfType(Builder $query, LocationType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    /**
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopeNotFrozen(Builder $query): Builder
    {
        return $query->where('is_frozen', false);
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
            'type' => LocationType::class,
            'allowed_status' => StockStatus::class,
            'pick_sequence' => 'integer',
            'is_pick_face' => 'boolean',
            'min_qty' => 'decimal:4',
            'max_qty' => 'decimal:4',
            'capacity_pallets' => 'integer',
            'capacity_cuft' => 'decimal:2',
            'max_weight_lb' => 'decimal:2',
            'is_system' => 'boolean',
            'is_frozen' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
