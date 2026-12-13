<?php

namespace Database\Seeders;

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalRule;
use Illuminate\Database\Seeder;

class ApprovalRulesSeeder extends Seeder
{
    /**
     * Seeds one approval rule per ApprovalRuleKey. Existing rules keep the owner's edits.
     */
    public function run(): void
    {
        foreach (ApprovalRuleKey::cases() as $rule) {
            ApprovalRule::query()->firstOrCreate(
                ['key' => $rule->value],
                [
                    'name' => $rule->getLabel(),
                    'escalate_after_minutes' => 240,
                    'escalate_to_role' => 'owner',
                    'is_active' => true,
                ],
            );
        }
    }
}
