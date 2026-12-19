<?php

namespace App\Models;

use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Models\Concerns\HidesSensitiveAttributes;
use App\Models\Concerns\TracksUserstamps;
use App\Services\Numbering\DocumentNumberService;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'code',
    'legal_name',
    'dba_name',
    'type',
    'status',
    'hold_reason',
    'tax_id',
    'is_1099_eligible',
    'payment_term_id',
    'lead_time_days',
    'minimum_order_cents',
    'default_warehouse_id',
    'email',
    'phone',
    'website',
    'remit_to_address',
    'notes',
    'ap_account_id',
    'legacy_fishbowl_id',
    'legacy_qbo_id',
    'created_by',
    'updated_by',
])]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory, HidesSensitiveAttributes, LogsActivity, SoftDeletes, TracksUserstamps;

    protected static function booted(): void
    {
        static::creating(function (Vendor $vendor): void {
            if (blank($vendor->code)) {
                $vendor->code = app(DocumentNumberService::class)->nextWithoutYear('vendor');
            }
        });
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    /**
     * @return HasMany<VendorContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(VendorContact::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /**
     * @return HasMany<DistributionAgreement, $this>
     */
    public function agreements(): HasMany
    {
        return $this->hasMany(DistributionAgreement::class);
    }

    /**
     * @return HasMany<VendorProduct, $this>
     */
    public function vendorProducts(): HasMany
    {
        return $this->hasMany(VendorProduct::class);
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'vendor_products')
            ->using(VendorProduct::class)
            ->withPivot(['id', 'product_unit_id', 'cost_cents', 'is_preferred'])
            ->withTimestamps();
    }

    /**
     * Whether any purchasing or payables transaction references this vendor. Phase 05 (purchase orders) and
     * Phase 14 (bills, payments) add their checks here. Until then no transactions exist.
     */
    public function hasTransactions(): bool
    {
        return false;
    }

    /**
     * @param  Builder<Vendor>  $query
     * @return Builder<Vendor>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', VendorStatus::Active->value);
    }

    /**
     * @param  Builder<Vendor>  $query
     * @return Builder<Vendor>
     */
    public function scopeEligible1099(Builder $query): Builder
    {
        return $query->where('is_1099_eligible', true);
    }

    public function sensitiveAttributesAbility(): string
    {
        return 'view_vendor_private';
    }

    /**
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return ['tax_id', 'payment_term_id', 'remit_to_address', 'minimum_order_cents'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // The tax ID is encrypted at rest and must not be copied into the activity log.
        return LogOptions::defaults()->logAll()->logExcept(['tax_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => VendorType::class,
            'status' => VendorStatus::class,
            'tax_id' => 'encrypted',
            'is_1099_eligible' => 'boolean',
            'lead_time_days' => 'integer',
            'minimum_order_cents' => 'integer',
            'default_warehouse_id' => 'integer',
            'remit_to_address' => 'array',
        ];
    }
}
