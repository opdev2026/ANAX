<?php

namespace App\Models;

use App\Enums\ReasonCodeType;
use Database\Factories\ReasonCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['type', 'code', 'name', 'gl_account_id', 'requires_photo', 'is_active'])]
class ReasonCode extends Model
{
    /** @use HasFactory<ReasonCodeFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @param  Builder<ReasonCode>  $query
     * @return Builder<ReasonCode>
     */
    public function scopeOfType(Builder $query, ReasonCodeType $type): Builder
    {
        return $query->where('type', $type->value);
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
            'type' => ReasonCodeType::class,
            'requires_photo' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
