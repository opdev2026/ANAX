<?php

namespace App\Models;

use App\Enums\PaymentTermType;
use Database\Factories\PaymentTermFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['code', 'name', 'type', 'net_days', 'discount_percent', 'discount_days', 'is_active'])]
class PaymentTerm extends Model
{
    /** @use HasFactory<PaymentTermFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @param  Builder<PaymentTerm>  $query
     * @return Builder<PaymentTerm>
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
            'type' => PaymentTermType::class,
            'net_days' => 'integer',
            'discount_percent' => 'decimal:4',
            'discount_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
