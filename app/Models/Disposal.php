<?php

namespace App\Models;

use App\Enums\DisposalState;
use App\Enums\DisposalType;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\DisposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'number',
    'type',
    'warehouse_id',
    'state',
    'reason_code_id',
    'recipient_name',
    'recipient_details',
    'total_value_cents',
    'requested_by',
    'approved_by',
    'approved_at',
    'posted_at',
    'notes',
    'created_by',
])]
class Disposal extends Model implements HasMedia
{
    /** @use HasFactory<DisposalFactory> */
    use HasApprovals, HasDocumentNumber, HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected static string $documentType = 'disposal';

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<DisposalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DisposalLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos');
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
            'type' => DisposalType::class,
            'state' => DisposalState::class,
            'total_value_cents' => 'integer',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }
}
