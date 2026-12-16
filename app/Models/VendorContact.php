<?php

namespace App\Models;

use Database\Factories\VendorContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['vendor_id', 'name', 'title', 'email', 'phone', 'is_primary', 'receives_po'])]
class VendorContact extends Model
{
    /** @use HasFactory<VendorContactFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'receives_po' => 'boolean',
        ];
    }
}
