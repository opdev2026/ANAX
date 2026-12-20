<?php

namespace App\Models;

use App\Enums\CloseoutAction;
use Database\Factories\CloseoutReviewLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One lot (or one slow-moving product) in a closeout review. result points at the document the chosen action created:
 * a kit build draft, a markdown, a closeout lot, a disposal. Offers and vendor returns have no document yet.
 */
#[Fillable([
    'closeout_review_id',
    'lot_id',
    'product_id',
    'qty_base',
    'unit_cost_cents',
    'current_price_cents',
    'days_to_expiry',
    'days_without_sale',
    'suggested_action',
    'chosen_action',
    'new_price_cents',
    'target_customer_ids',
    'result_type',
    'result_id',
    'note',
])]
class CloseoutReviewLine extends Model
{
    /** @use HasFactory<CloseoutReviewLineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<CloseoutReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(CloseoutReview::class, 'closeout_review_id');
    }

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The document the decision created (a Disposal, a KitBuild, a LotMarkdown), or null.
     *
     * @return MorphTo<Model, $this>
     */
    public function result(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:4',
            'unit_cost_cents' => 'integer',
            'current_price_cents' => 'integer',
            'new_price_cents' => 'integer',
            'days_to_expiry' => 'integer',
            'days_without_sale' => 'integer',
            'suggested_action' => CloseoutAction::class,
            'chosen_action' => CloseoutAction::class,
            'target_customer_ids' => 'array',
        ];
    }
}
