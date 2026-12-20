<?php

namespace App\Models;

use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\CloseoutReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The weekly review of short-dated lots and slow movers. Each line carries the decision taken on it.
 */
#[Fillable(['number', 'week_starting', 'warehouse_id', 'state', 'reviewed_by', 'completed_at'])]
class CloseoutReview extends Model
{
    /** @use HasFactory<CloseoutReviewFactory> */
    use HasDocumentNumber, HasFactory, LogsActivity, SoftDeletes;

    public const string STATE_OPEN = 'open';

    public const string STATE_COMPLETED = 'completed';

    protected static string $documentType = 'closeout_review';

    /**
     * @return HasMany<CloseoutReviewLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CloseoutReviewLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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
            'week_starting' => 'date',
            'completed_at' => 'datetime',
        ];
    }
}
