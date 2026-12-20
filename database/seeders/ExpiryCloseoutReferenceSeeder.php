<?php

namespace Database\Seeders;

use App\Enums\ApprovalRuleKey;
use App\Enums\MarkdownTrigger;
use App\Models\MarkdownRule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reference data for Phase 08 (expiry, closeout, markdowns, NRV, recall). Safe to run again: it only adds what is missing
 * and never resets a counter, a rule or a limit an owner has already changed.
 */
class ExpiryCloseoutReferenceSeeder extends Seeder
{
    /** Accountants may approve NRV write-downs up to this value (cents). Above it the Owner decides. */
    public const int ACCOUNTANT_NRV_LIMIT_CENTS = 100000;

    /**
     * Default markdowns: 20% off at 90 days left, then 40% off at 30 days, which also moves the lot to closeout.
     *
     * @var list<array{name: string, threshold_days: int, discount_percent: int, move_to_closeout: bool}>
     */
    private const array DEFAULT_MARKDOWNS = [
        ['name' => 'Expiry 90 days: 20% off', 'threshold_days' => 90, 'discount_percent' => 20, 'move_to_closeout' => false],
        ['name' => 'Expiry 30 days: 40% off, closeout', 'threshold_days' => 30, 'discount_percent' => 40, 'move_to_closeout' => true],
    ];

    public function run(PermissionRegistry $registry): void
    {
        $this->call([ApprovalRulesSeeder::class, DocumentSequenceSeeder::class]);

        foreach ($registry->allPermissions() as $permissionName) {
            Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        foreach ($registry->matrix() as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                continue;
            }

            $missing = array_values(array_diff($permissionNames, $role->permissions()->pluck('name')->all()));

            if ($missing !== []) {
                $role->givePermissionTo($missing);
            }
        }

        $accountant = Role::query()->where('name', 'accountant')->where('guard_name', 'web')->first();

        if ($accountant !== null) {
            RoleApprovalLimit::query()->firstOrCreate(
                ['role_id' => $accountant->getKey(), 'rule_key' => ApprovalRuleKey::NrvWritedown->value],
                ['max_value_cents' => self::ACCOUNTANT_NRV_LIMIT_CENTS],
            );
        }

        foreach (self::DEFAULT_MARKDOWNS as $markdown) {
            MarkdownRule::query()->firstOrCreate(
                ['name' => $markdown['name']],
                [
                    'category_id' => null,
                    'product_id' => null,
                    'applies_to_type' => null,
                    'trigger' => MarkdownTrigger::DaysToExpiry,
                    'threshold_days' => $markdown['threshold_days'],
                    'discount_percent' => $markdown['discount_percent'],
                    'move_to_closeout' => $markdown['move_to_closeout'],
                    'is_active' => true,
                ],
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
