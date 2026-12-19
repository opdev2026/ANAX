<?php

namespace App\Models;

use App\Enums\ReceiptState;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\TracksUserstamps;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Goods received against one purchase order. Draft receipts are edited freely; confirming writes the stock movements
 * through InventoryService and the quantities onto the purchase order. Totals are kept by ReceivingService.
 */
#[Fillable([
    'number',
    'purchase_order_id',
    'vendor_id',
    'warehouse_id',
    'state',
    'vendor_packing_slip',
    'received_at',
    'received_by',
    'confirmed_at',
    'has_discrepancy',
    'notes',
    'estimated_charges_cents',
    'actual_charges_cents',
    'voided_by',
    'voided_at',
    'void_reason',
    'created_by',
    'updated_by',
])]
class Receipt extends Model implements HasMedia
{
    /** @use HasFactory<ReceiptFactory> */
    use HasDocumentNumber, HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes, TracksUserstamps;

    protected static string $documentType = 'receipt';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('damage_photos');
        $this->addMediaCollection('paperwork');
    }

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

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<ReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class)->orderBy('id');
    }

    /**
     * @return HasManyThrough<ReceiptLineLot, ReceiptLine, $this>
     */
    public function lots(): HasManyThrough
    {
        return $this->hasManyThrough(ReceiptLineLot::class, ReceiptLine::class);
    }

    /**
     * @return HasMany<LandedCostAllocation, $this>
     */
    public function landedCostAllocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class)->orderBy('id');
    }

    /**
     * Put-away tasks are sourced from the receipt (source morph), one per receipt line lot.
     *
     * @return MorphMany<PutawayTask, $this>
     */
    public function putawayTasks(): MorphMany
    {
        return $this->morphMany(PutawayTask::class, 'source')->orderBy('id');
    }

    /**
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('state', ReceiptState::Confirmed->value);
    }

    /**
     * The receipt's goods value at ordered cost, summed in the database.
     */
    public function totalValueCents(): int
    {
        return (int) $this->lines()
            ->selectRaw('COALESCE(SUM(ROUND(qty_base * unit_cost_cents)), 0) as value')
            ->value('value');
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
            'state' => ReceiptState::class,
            'received_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'voided_at' => 'datetime',
            'has_discrepancy' => 'boolean',
            'estimated_charges_cents' => 'integer',
            'actual_charges_cents' => 'integer',
        ];
    }
}
