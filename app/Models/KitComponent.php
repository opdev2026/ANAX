<?php

namespace App\Models;

use Database\Factories\KitComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One line of a kit's bill of components. Assembly only: this is not a manufacturing BOM.
 */
#[Fillable(['kit_product_id', 'component_product_id', 'component_unit_id', 'qty'])]
class KitComponent extends Model
{
    /** @use HasFactory<KitComponentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'kit_product_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'component_unit_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
        ];
    }
}
