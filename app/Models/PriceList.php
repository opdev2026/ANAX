<?php

namespace App\Models;

use App\Enums\PriceListType;
use Database\Factories\PriceListFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['name', 'type', 'customer_id', 'parent_price_list_id', 'is_tax_inclusive', 'is_active'])]
class PriceList extends Model
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'parent_price_list_id');
    }

    /**
     * @return HasMany<PriceList, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(PriceList::class, 'parent_price_list_id');
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @param  Builder<PriceList>  $query
     * @return Builder<PriceList>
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
            'type' => PriceListType::class,
            'customer_id' => 'integer',
            'is_tax_inclusive' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
