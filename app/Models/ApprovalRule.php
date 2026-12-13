<?php

namespace App\Models;

use App\Enums\ApprovalRuleKey;
use Database\Factories\ApprovalRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['key', 'name', 'escalate_after_minutes', 'escalate_to_role', 'is_active'])]
class ApprovalRule extends Model
{
    /** @use HasFactory<ApprovalRuleFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @param  Builder<ApprovalRule>  $query
     * @return Builder<ApprovalRule>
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
            'key' => ApprovalRuleKey::class,
            'escalate_after_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
