<?php

namespace App\Models;

use Database\Factories\DisposalLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['disposal_id', 'product_id', 'lot_id', 'location_id', 'qty_base', 'unit_cost_cents', 'value_cents'])]
class DisposalLine extends Model
{
    /** @use HasFactory<DisposalLineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Disposal, $this>
     */
    public function disposal(): BelongsTo
    {
        return $this->belongsTo(Disposal::class);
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
            'value_cents' => 'integer',
        ];
    }
}
