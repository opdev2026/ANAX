<?php

namespace App\Models;

use App\Enums\RecallState;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\RecallFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A recall of one or more lots: holds their stock, lists every customer who received them and tracks notices and
 * returns. Decisions that need Phase 09 or 12 documents are recorded in the activity log.
 */
#[Fillable(['number', 'reason', 'vendor_id', 'state', 'opened_by', 'closed_by', 'closed_at'])]
class Recall extends Model
{
    /** @use HasFactory<RecallFactory> */
    use HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes;

    protected static string $documentType = 'recall';

    /**
     * @return BelongsToMany<Lot, $this>
     */
    public function lots(): BelongsToMany
    {
        return $this->belongsToMany(Lot::class, 'recall_lots')
            ->using(RecallLot::class)
            ->withPivot('id')
            ->withTimestamps()
            ->orderBy('lots.id');
    }

    /**
     * @return HasMany<RecallCustomer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(RecallCustomer::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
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
            'state' => RecallState::class,
            'closed_at' => 'datetime',
        ];
    }
}
