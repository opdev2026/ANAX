<?php

namespace App\Models;

use App\Models\Concerns\ReusesTrashedDuplicate;
use Database\Factories\ProductUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'product_id',
    'unit_of_measure_id',
    'factor',
    'can_buy',
    'can_sell',
    'can_sell_retail',
    'is_default_purchase',
    'is_default_sale',
    'weight_lb',
    'length_in',
    'width_in',
    'height_in',
])]
class ProductUnit extends Model
{
    /** @use HasFactory<ProductUnitFactory> */
    use HasFactory, LogsActivity, ReusesTrashedDuplicate, SoftDeletes;

    /**
     * @return array<int, string>
     */
    public function uniqueKeyColumns(): array
    {
        return ['product_id', 'unit_of_measure_id'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<UnitOfMeasure, $this>
     */
    public function unitOfMeasure(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class);
    }

    /**
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * Needs the unitOfMeasure relation loaded. Example: "Carton (24 pcs)".
     */
    public function label(): Attribute
    {
        return Attribute::get(function (): string {
            $name = $this->unitOfMeasure->name;

            if ($this->unitOfMeasure->is_base) {
                return $name;
            }

            return $name.' ('.rtrim(rtrim(number_format((float) $this->factor, 4, '.', ''), '0'), '.').' pcs)';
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
            'factor' => 'decimal:4',
            'can_buy' => 'boolean',
            'can_sell' => 'boolean',
            'can_sell_retail' => 'boolean',
            'is_default_purchase' => 'boolean',
            'is_default_sale' => 'boolean',
            'weight_lb' => 'decimal:4',
            'length_in' => 'decimal:2',
            'width_in' => 'decimal:2',
            'height_in' => 'decimal:2',
        ];
    }
}
