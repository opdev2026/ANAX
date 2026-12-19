<?php

namespace App\Models;

use App\Enums\AbcClass;
use Database\Factories\ProductAbcClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A product's value class in one warehouse, refreshed monthly from twelve months of cost of goods issued.
 */
#[Fillable(['product_id', 'warehouse_id', 'abc_class', 'annual_value_cents', 'computed_at'])]
class ProductAbcClass extends Model
{
    /** @use HasFactory<ProductAbcClassFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abc_class' => AbcClass::class,
            'annual_value_cents' => 'integer',
            'computed_at' => 'datetime',
        ];
    }
}
