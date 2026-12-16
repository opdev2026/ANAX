<?php

namespace App\Models;

use Database\Factories\VendorPriceBreakFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['vendor_product_id', 'min_qty', 'cost_cents'])]
class VendorPriceBreak extends Model
{
    /** @use HasFactory<VendorPriceBreakFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<VendorProduct, $this>
     */
    public function vendorProduct(): BelongsTo
    {
        return $this->belongsTo(VendorProduct::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_qty' => 'decimal:4',
            'cost_cents' => 'integer',
        ];
    }
}
