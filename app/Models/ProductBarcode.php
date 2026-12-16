<?php

namespace App\Models;

use App\Enums\BarcodeType;
use App\Models\Concerns\ReusesTrashedDuplicate;
use Database\Factories\ProductBarcodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['product_id', 'product_variant_id', 'product_unit_id', 'barcode', 'type', 'is_primary'])]
class ProductBarcode extends Model
{
    /** @use HasFactory<ProductBarcodeFactory> */
    use HasFactory, LogsActivity, ReusesTrashedDuplicate, SoftDeletes;

    protected static function booted(): void
    {
        // Nested repeaters save barcodes through their unit, so the owning product is filled from it.
        static::creating(function (ProductBarcode $barcode): void {
            if ($barcode->product_id === null && $barcode->product_unit_id !== null) {
                $barcode->product_id = ProductUnit::query()->whereKey($barcode->product_unit_id)->value('product_id');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    public function uniqueKeyColumns(): array
    {
        return ['barcode'];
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
            'type' => BarcodeType::class,
            'is_primary' => 'boolean',
        ];
    }
}
