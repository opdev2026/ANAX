<?php

namespace App\Models;

use App\Enums\UnitConversionType;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\UnitConversionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Log of a unit break or repack. Stock stays in base units, so the log is the trace of the change, not a quantity change.
 */
#[Fillable([
    'number',
    'type',
    'product_id',
    'lot_id',
    'location_id',
    'from_unit_id',
    'from_uom_qty',
    'to_unit_id',
    'to_uom_qty',
    'pallet_id',
    'source_type',
    'source_id',
    'user_id',
])]
class UnitConversion extends Model
{
    /** @use HasFactory<UnitConversionFactory> */
    use HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes;

    protected static string $documentType = 'unit_conversion';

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
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'from_unit_id');
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'to_unit_id');
    }

    /**
     * @return BelongsTo<Pallet, $this>
     */
    public function pallet(): BelongsTo
    {
        return $this->belongsTo(Pallet::class);
    }

    /**
     * The pick line or other document that caused the break, when there was one.
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
            'type' => UnitConversionType::class,
            'from_uom_qty' => 'decimal:4',
            'to_uom_qty' => 'decimal:4',
        ];
    }
}
