<?php

namespace App\Models;

use Database\Factories\LotMarkdownFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A price for one base unit of a lot, from a markdown rule (applied_by null) or a manager's review decision. The price
 * in force is the row with no effective_to whose effective_from has passed.
 */
#[Fillable([
    'lot_id',
    'markdown_rule_id',
    'closeout_review_line_id',
    'previous_price_cents',
    'new_price_cents',
    'discount_percent',
    'effective_from',
    'effective_to',
    'applied_by',
])]
class LotMarkdown extends Model
{
    /** @use HasFactory<LotMarkdownFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return BelongsTo<MarkdownRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(MarkdownRule::class, 'markdown_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /**
     * Prices in force now: started and not yet ended.
     *
     * @param  Builder<LotMarkdown>  $query
     * @return Builder<LotMarkdown>
     */
    public function scopeEffective(Builder $query): Builder
    {
        return $query
            ->where('effective_from', '<=', now())
            ->where(fn (Builder $open) => $open->whereNull('effective_to')->orWhere('effective_to', '>', now()));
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
            'previous_price_cents' => 'integer',
            'new_price_cents' => 'integer',
            'discount_percent' => 'decimal:4',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }
}
