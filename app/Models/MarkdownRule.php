<?php

namespace App\Models;

use App\Enums\MarkdownTrigger;
use Database\Factories\MarkdownRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['name', 'category_id', 'product_id', 'applies_to_type', 'trigger', 'threshold_days', 'discount_percent', 'move_to_closeout', 'is_active'])]
class MarkdownRule extends Model
{
    /** @use HasFactory<MarkdownRuleFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @param  Builder<MarkdownRule>  $query
     * @return Builder<MarkdownRule>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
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
            'trigger' => MarkdownTrigger::class,
            'threshold_days' => 'integer',
            'discount_percent' => 'decimal:4',
            'move_to_closeout' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
