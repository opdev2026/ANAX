<?php

namespace App\Models;

use App\Enums\ApprovalRuleKey;
use App\Enums\PurchaseOrderState;
use App\Enums\PurchaseOrderType;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\TracksUserstamps;
use App\Services\Approvals\ApproverResolver;
use Carbon\CarbonInterface;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A purchase order: the commitment made before goods arrive. Totals and received/billed values are stored and kept
 * up to date by PurchaseOrderService, so lists never sum lines in PHP.
 */
#[Fillable([
    'number',
    'revision',
    'vendor_id',
    'warehouse_id',
    'type',
    'state',
    'order_date',
    'expected_date',
    'payment_term_id',
    'vendor_reference',
    'ship_via',
    'notes',
    'internal_notes',
    'subtotal_cents',
    'charges_cents',
    'total_cents',
    'deposit_cents',
    'received_value_cents',
    'billed_value_cents',
    'approved_by',
    'approved_at',
    'sent_at',
    'sent_to',
    'fully_received_at',
    'closed_at',
    'closed_reason',
    'cancelled_at',
    'cancel_reason',
    'created_by',
    'updated_by',
])]
class PurchaseOrder extends Model implements HasMedia
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasApprovals, HasDocumentNumber, HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes, TracksUserstamps;

    protected static string $documentType = 'purchase_order';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents');
        $this->addMediaCollection('closeout_photos');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('line_no')->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseOrderCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(PurchaseOrderCharge::class)->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseOrderRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(PurchaseOrderRevision::class)->orderByDesc('revision');
    }

    /**
     * @return HasMany<VendorDeposit, $this>
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(VendorDeposit::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Receipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderByDesc('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('state', array_map(fn (PurchaseOrderState $state): string => $state->value, PurchaseOrderState::openStates()));
    }

    /**
     * Past the expected date and still not fully received.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeOverdue(Builder $query, ?CarbonInterface $today = null): Builder
    {
        return $query
            ->whereIn('state', [PurchaseOrderState::Approved->value, PurchaseOrderState::Sent->value, PurchaseOrderState::PartlyReceived->value])
            ->whereDate('expected_date', '<', ($today ?? now())->toDateString());
    }

    /**
     * Mirrors scopeOverdue for a single order.
     */
    public function isOverdue(?CarbonInterface $today = null): bool
    {
        return in_array($this->state, [PurchaseOrderState::Approved, PurchaseOrderState::Sent, PurchaseOrderState::PartlyReceived], true)
            && $this->expected_date !== null
            && $this->expected_date->lt(($today ?? now())->startOfDay());
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeForVendor(Builder $query, int $vendorId): Builder
    {
        return $query->where('vendor_id', $vendorId);
    }

    /**
     * Recomputes the stored totals from the lines, charges and deposits (three aggregate queries).
     */
    public function recalculateTotals(): void
    {
        $subtotal = (int) $this->lines()->sum('line_total_cents');
        $charges = (int) $this->charges()->sum('estimated_cents');
        $deposits = (int) VendorDeposit::query()->where('purchase_order_id', $this->getKey())->sum('amount_cents');

        $this->forceFill([
            'subtotal_cents' => $subtotal,
            'charges_cents' => $charges,
            'total_cents' => $subtotal + $charges,
            'deposit_cents' => $deposits,
        ])->save();
    }

    /**
     * Every line is received or cancelled in full (nothing is still expected from the vendor).
     */
    public function isFullyReceived(): bool
    {
        return $this->lines()->exists()
            && ! $this->lines()->whereRaw('(qty_received_base + qty_cancelled_base) < qty_base - 0.00005')->exists();
    }

    /**
     * Every received quantity has been billed.
     */
    public function isFullyBilled(): bool
    {
        return ! $this->lines()->whereRaw('qty_billed_base < qty_received_base - 0.00005')->exists();
    }

    /**
     * What is still expected on one line: ordered less received and cancelled, never negative.
     */
    public function openQtyFor(PurchaseOrderLine $line): float
    {
        return max(0.0, round((float) $line->qty_base - (float) $line->qty_received_base - (float) $line->qty_cancelled_base, 4));
    }

    /**
     * Whether this user's approval limit does not cover the PO total. Without a limit row the user is unlimited.
     */
    public function requiresApproval(User $user): bool
    {
        $rule = ApprovalRuleKey::PurchaseOrderOverValue;
        $limit = app(ApproverResolver::class)->limitsForUsers([$user->getKey()], $rule)[$user->getKey()][$rule->value] ?? null;

        return $limit !== null && ! $limit->covers((int) $this->total_cents, null);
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
            'state' => PurchaseOrderState::class,
            'type' => PurchaseOrderType::class,
            'revision' => 'integer',
            'order_date' => 'date',
            'expected_date' => 'date',
            'subtotal_cents' => 'integer',
            'charges_cents' => 'integer',
            'total_cents' => 'integer',
            'deposit_cents' => 'integer',
            'received_value_cents' => 'integer',
            'billed_value_cents' => 'integer',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'sent_to' => 'array',
            'fully_received_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
