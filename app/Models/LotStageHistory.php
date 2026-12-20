<?php

namespace App\Models;

use App\Enums\LotStage;
use Database\Factories\LotStageHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One stage change of a lot: from, to, the days left at the time and why (nightly, manual, receipt, expiry_correction).
 */
#[Fillable(['lot_id', 'from_stage', 'to_stage', 'days_to_expiry', 'reason', 'user_id'])]
class LotStageHistory extends Model
{
    /** @use HasFactory<LotStageHistoryFactory> */
    use HasFactory, SoftDeletes;

    public const string REASON_NIGHTLY = 'nightly';

    public const string REASON_MANUAL = 'manual';

    public const string REASON_RECEIPT = 'receipt';

    public const string REASON_EXPIRY_CORRECTION = 'expiry_correction';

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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_stage' => LotStage::class,
            'to_stage' => LotStage::class,
            'days_to_expiry' => 'integer',
        ];
    }
}
