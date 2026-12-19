<?php

namespace App\Models;

use Database\Factories\KitBuildLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A component lot consumed by a kit build. Keeps the trace from a kit lot back to the component lots it came from.
 */
#[Fillable(['kit_build_id', 'component_product_id', 'lot_id', 'location_id', 'qty_base', 'unit_cost_cents'])]
class KitBuildLine extends Model
{
    /** @use HasFactory<KitBuildLineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<KitBuild, $this>
     */
    public function kitBuild(): BelongsTo
    {
        return $this->belongsTo(KitBuild::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function componentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:4',
            'unit_cost_cents' => 'integer',
        ];
    }
}
