<?php

namespace App\Models;

use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\StockCountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A physical count of part of one warehouse. Expected quantities are snapshotted into lines when it starts; they are
 * never shown to the people counting.
 */
#[Fillable([
    'number',
    'warehouse_id',
    'type',
    'state',
    'scope',
    'is_blind',
    'freeze_movements',
    'scheduled_for',
    'started_at',
    'review_at',
    'approved_at',
    'posted_at',
    'approved_by',
    'total_variance_value_cents',
    'frozen_location_ids',
    'notes',
    'created_by',
])]
class StockCount extends Model
{
    /** @use HasFactory<StockCountFactory> */
    use HasApprovals, HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes;

    protected static string $documentType = 'stock_count';

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('id');
    }

    /**
     * @return HasMany<StockCountAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(StockCountAssignment::class);
    }

    /**
     * @return HasOne<StockAdjustment, $this>
     */
    public function adjustment(): HasOne
    {
        return $this->hasOne(StockAdjustment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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
            'type' => StockCountType::class,
            'state' => StockCountState::class,
            'scope' => 'array',
            'is_blind' => 'boolean',
            'freeze_movements' => 'boolean',
            'scheduled_for' => 'date',
            'started_at' => 'datetime',
            'review_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'frozen_location_ids' => 'array',
            'total_variance_value_cents' => 'integer',
        ];
    }
}
