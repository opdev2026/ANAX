<?php

namespace App\Models;

use App\Enums\ApprovalRuleKey;
use App\Models\Concerns\ReusesTrashedDuplicate;
use Database\Factories\UserApprovalLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'rule_key', 'max_value_cents', 'max_percent'])]
class UserApprovalLimit extends Model
{
    /** @use HasFactory<UserApprovalLimitFactory> */
    use HasFactory, ReusesTrashedDuplicate, SoftDeletes;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<string>
     */
    public function uniqueKeyColumns(): array
    {
        return ['user_id', 'rule_key'];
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
