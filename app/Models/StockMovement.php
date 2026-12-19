<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Exceptions\ImmutableRecordException;
use App\Models\Concerns\HidesSensitiveAttributes;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The immutable stock ledger. Rows are only inserted; updating or deleting one throws. A correction is a Reversal
 * movement that points at the original through reverses_movement_id.
 */
#[Fillable([
    'uuid',
    'batch_uuid',
    'type',
    'product_id',
    'product_variant_id',
    'lot_id',
    'warehouse_id',
    'from_location_id',
    'to_location_id',
    'from_status',
    'to_status',
    'pallet_id',
    'from_pallet_id',
    'to_pallet_id',
    'qty',
    'uom_id',
    'uom_qty',
    'unit_cost_cents',
    'total_cost_cents',
    'source_type',
    'source_id',
    'reason_code_id',
    'reverses_movement_id',
    'notes',
    'user_id',
    'occurred_at',
    'created_at',
])]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory, HidesSensitiveAttributes, SoftDeletes;

    /** The ledger has no updated_at: nothing changes after insert. */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn (StockMovement $movement) => throw ImmutableRecordException::forModel('Stock movement'));
        static::deleting(fn (StockMovement $movement) => throw ImmutableRecordException::forModel('Stock movement'));
        static::forceDeleting(fn (StockMovement $movement) => throw ImmutableRecordException::forModel('Stock movement'));
        static::restoring(fn (StockMovement $movement) => throw ImmutableRecordException::forModel('Stock movement'));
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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'uom_id');
    }

    /**
     * The document that caused the movement (receipt line, pick line, adjustment line, ...).
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The movement this one reverses.
     *
     * @return BelongsTo<StockMovement, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_movement_id');
    }

    /**
     * The reversal that undid this movement, if any.
     *
     * @return HasOne<StockMovement, $this>
     */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_movement_id');
    }

    /**
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public function scopeOfType(Builder $query, MovementType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    /**
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return ['unit_cost_cents', 'total_cost_cents'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'from_status' => StockStatus::class,
            'to_status' => StockStatus::class,
            'qty' => 'decimal:4',
            'uom_qty' => 'decimal:4',
            'unit_cost_cents' => 'integer',
            'total_cost_cents' => 'integer',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
