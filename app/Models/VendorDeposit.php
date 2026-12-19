<?php

namespace App\Models;

use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\TracksUserstamps;
use Database\Factories\VendorDepositFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money paid to a vendor ahead of goods or a bill. Applied to bills in Phase 14.
 */
#[Fillable([
    'number',
    'vendor_id',
    'purchase_order_id',
    'amount_cents',
    'applied_cents',
    'paid_on',
    'method',
    'bank_account_id',
    'reference',
    'created_by',
])]
class VendorDeposit extends Model
{
    /** @use HasFactory<VendorDepositFactory> */
    use HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes, TracksUserstamps;

    protected static string $documentType = 'vendor_deposit';

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
            'amount_cents' => 'integer',
            'applied_cents' => 'integer',
            'paid_on' => 'date',
        ];
    }
}
