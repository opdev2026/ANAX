<?php

namespace App\Models;

use App\Enums\AddressType;
use App\Enums\ApprovalRuleKey;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\CreditStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\TracksUserstamps;
use App\Services\Numbering\DocumentNumberService;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'account_number',
    'type',
    'status',
    'business_name',
    'first_name',
    'last_name',
    'display_name',
    'phone',
    'email',
    'price_list_id',
    'payment_term_id',
    'credit_limit_cents',
    'credit_status',
    'balance_cents',
    'overdue_cents',
    'assigned_seller_id',
    'is_tax_exempt',
    'min_shelf_life_days',
    'first_order_discount_used',
    'hold_reason',
    'approved_by',
    'approved_at',
    'rejection_reason',
    'source',
    'ar_account_id',
    'legacy_fishbowl_id',
    'legacy_qbo_id',
    'created_by',
    'updated_by',
])]
class Customer extends Model implements HasMedia
{
    /** @use HasFactory<CustomerFactory> */
    use HasApprovals, HasFactory, InteractsWithMedia, LogsActivity, Notifiable, SoftDeletes, TracksUserstamps;

    protected static function booted(): void
    {
        static::creating(function (Customer $customer): void {
            if (blank($customer->account_number)) {
                $customer->account_number = app(DocumentNumberService::class)->nextWithoutYear('customer');
            }
        });

        static::saving(function (Customer $customer): void {
            $customer->display_name = filled($customer->business_name)
                ? $customer->business_name
                : trim(implode(' ', array_filter([$customer->first_name, $customer->last_name])));
        });
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedSeller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_seller_id');
    }

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->orderBy('id');
    }

    /**
     * @return HasOne<CustomerAddress, $this>
     */
    public function billingAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)
            ->where('type', AddressType::Billing->value)
            ->where('is_default', true);
    }

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function shippingAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)
            ->where('type', AddressType::Shipping->value)
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    /**
     * @return HasMany<CustomerContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class)->orderBy('id');
    }

    /**
     * @return HasMany<ResaleCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(ResaleCertificate::class)->orderByDesc('id');
    }

    /**
     * The resale permit that is valid today with the latest expiry date. Null when none is valid.
     *
     * @return HasOne<ResaleCertificate, $this>
     */
    public function validResaleCertificate(): HasOne
    {
        return $this->hasOne(ResaleCertificate::class)->ofMany(
            ['expires_on' => 'MAX', 'id' => 'MAX'],
            fn (Builder $certificate) => $certificate
                ->where('type', CertificateType::ResalePermit->value)
                ->where('status', CertificateStatus::Valid->value)
                ->whereDate('expires_on', '>=', now()->toDateString()),
        );
    }

    /**
     * @return HasMany<CreditRequest, $this>
     */
    public function creditRequests(): HasMany
    {
        return $this->hasMany(CreditRequest::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<CustomerNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->orderByDesc('id');
    }

    /**
     * Whether a valid resale permit exempts this customer from sales tax right now.
     */
    public function isTaxExempt(): bool
    {
        return $this->validResaleCertificate()->exists();
    }

    /**
     * Whether any quote, sales order, invoice, payment or return references this customer. Phase 09 (sales),
     * Phase 11 (fulfillment and invoicing), Phase 12 (returns) and Phase 14 (payments) add their checks here.
     * Until then no transactions exist.
     */
    public function hasTransactions(): bool
    {
        return false;
    }

    /**
     * The wholesale-account approval still awaiting a decision, if any. Eager-loaded by the customer list so the
     * Approve/Reject actions need no per-row query.
     *
     * @return MorphOne<ApprovalRequest, $this>
     */
    public function pendingWholesaleApproval(): MorphOne
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable')->ofMany(
            ['id' => 'max'],
            fn (Builder $query): Builder => $query->pending()->where('rule_key', ApprovalRuleKey::WholesaleAccountApproval->value),
        );
    }

    /**
     * Customers may place orders only when Active. Pending, rejected, on-hold and inactive accounts may not.
     */
    public function canPlaceOrders(): bool
    {
        return $this->status === CustomerStatus::Active;
    }

    public function isOverdue(): bool
    {
        return (int) $this->overdue_cents > 0;
    }

    /**
     * Credit limit not yet used, in cents. Negative when the balance is over the limit.
     */
    public function availableCreditCents(): int
    {
        return (int) $this->credit_limit_cents - (int) $this->balance_cents;
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents');
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', CustomerStatus::Active->value);
    }

    /**
     * Customers an order can be placed for. Same rule as canPlaceOrders(), for queries.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeOrderable(Builder $query): Builder
    {
        return $query->where('status', CustomerStatus::Active->value);
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeWholesale(Builder $query): Builder
    {
        return $query->where('type', CustomerType::Wholesale->value);
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeOnHold(Builder $query): Builder
    {
        return $query->where('status', CustomerStatus::OnHold->value);
    }

    /**
     * Sellers without scope_all_customers see only the customers assigned to them. Used by lists, global search and
     * relation selects, so one rule covers every place a customer can be picked.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('scope_all_customers')) {
            return $query;
        }

        return $query->where('assigned_seller_id', $user->getKey());
    }

    /**
     * Name, phone, account number and email.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $match) => $match
            ->where('display_name', 'like', $like)
            ->orWhere('business_name', 'like', $like)
            ->orWhere('first_name', 'like', $like)
            ->orWhere('last_name', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('account_number', 'like', $like));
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
            'type' => CustomerType::class,
            'status' => CustomerStatus::class,
            'credit_status' => CreditStatus::class,
            'credit_limit_cents' => 'integer',
            'balance_cents' => 'integer',
            'overdue_cents' => 'integer',
            'is_tax_exempt' => 'boolean',
            'min_shelf_life_days' => 'integer',
            'first_order_discount_used' => 'boolean',
            'approved_at' => 'datetime',
            'ar_account_id' => 'integer',
        ];
    }
}
