<?php

namespace App\Models;

use App\Enums\AllocationBasis;
use App\Enums\ChargeType;
use Database\Factories\PurchaseOrderChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An expected landed-cost charge on a PO (freight, duty, brokerage, pallet fees), spread over the lines by its basis.
 */
#[Fillable([
    'purchase_order_id',
    'type',
    'description',
    'vendor_id',
    'estimated_cents',
    'allocation_basis',
])]
class PurchaseOrderCharge extends Model
{
    /** @use HasFactory<PurchaseOrderChargeFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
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
            'type' => ChargeType::class,
            'estimated_cents' => 'integer',
            'allocation_basis' => AllocationBasis::class,
        ];
    }
}
