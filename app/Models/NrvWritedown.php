<?php

namespace App\Models;

use App\Enums\WriteDownState;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\NrvWritedownFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A proposed reduction of a lot's carrying cost to its net realisable value: (cost - NRV) x qty. Approved through the
 * approvals engine. journal_entry_id stays null until Phase 13 posts the journal from NrvWritedownApproved.
 */
#[Fillable([
    'number',
    'lot_id',
    'qty_base',
    'unit_cost_cents',
    'nrv_per_unit_cents',
    'writedown_cents',
    'state',
    'proposed_at',
    'approved_by',
    'approved_at',
    'journal_entry_id',
])]
class NrvWritedown extends Model
{
    /** @use HasFactory<NrvWritedownFactory> */
    use HasApprovals, HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes;

    protected static string $documentType = 'nrv_writedown';

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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
            'qty_base' => 'decimal:4',
            'unit_cost_cents' => 'integer',
            'nrv_per_unit_cents' => 'integer',
            'writedown_cents' => 'integer',
            'state' => WriteDownState::class,
            'proposed_at' => 'datetime',
            'approved_at' => 'datetime',
            'journal_entry_id' => 'integer',
        ];
    }
}
