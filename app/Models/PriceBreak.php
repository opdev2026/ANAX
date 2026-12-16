<?php

namespace App\Models;

use Database\Factories\PriceBreakFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['price_list_item_id', 'min_qty', 'price_cents'])]
class PriceBreak extends Model
{
    /** @use HasFactory<PriceBreakFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<PriceListItem, $this>
     */
    public function priceListItem(): BelongsTo
    {
        return $this->belongsTo(PriceListItem::class);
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
            'min_qty' => 'decimal:4',
            'price_cents' => 'integer',
        ];
    }
}
