<?php

namespace App\Models;

use App\Enums\ApprovalRuleKey;
use App\Models\Concerns\ReusesTrashedDuplicate;
use Database\Factories\RoleApprovalLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['role_id', 'rule_key', 'max_value_cents', 'max_percent'])]
class RoleApprovalLimit extends Model
{
    /** @use HasFactory<RoleApprovalLimitFactory> */
    use HasFactory, ReusesTrashedDuplicate, SoftDeletes;

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return list<string>
     */
    public function uniqueKeyColumns(): array
    {
        return ['role_id', 'rule_key'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule_key' => ApprovalRuleKey::class,
            'max_value_cents' => 'integer',
            'max_percent' => 'decimal:4',
        ];
    }
}
