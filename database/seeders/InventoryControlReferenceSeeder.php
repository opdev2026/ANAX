<?php

namespace Database\Seeders;

use App\Enums\ApprovalRuleKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reference data for Phase 07 (inventory control). Safe to run again: it only adds what is missing and never resets a
 * document counter, a reason code or a permission an owner has already changed.
 */
class InventoryControlReferenceSeeder extends Seeder
{
    /**
     * Operational approvals a manager may decide up to this value (cents). Above it the Owner decides.
     */
    public const int MANAGER_APPROVAL_LIMIT_CENTS = 100000;

    /** @var list<ApprovalRuleKey> */
    private const array MANAGER_LIMITED_RULES = [
        ApprovalRuleKey::StockAdjustmentOverValue,
        ApprovalRuleKey::CountVariance,
        ApprovalRuleKey::WriteOff,
    ];

    public function run(PermissionRegistry $registry): void
    {
        $this->call([ApprovalRulesSeeder::class, ReasonCodeSeeder::class, DocumentSequenceSeeder::class]);

        foreach ($registry->allPermissions() as $permissionName) {
            Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        foreach ($registry->matrix() as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                continue;
            }

            $granted = $role->permissions()->pluck('name')->all();
            $missing = array_values(array_diff($permissionNames, $granted));

            if ($missing !== []) {
                $role->givePermissionTo($missing);
            }
        }

        $manager = Role::query()->where('name', 'manager')->where('guard_name', 'web')->first();

        if ($manager !== null) {
            foreach (self::MANAGER_LIMITED_RULES as $rule) {
                RoleApprovalLimit::query()->firstOrCreate(
                    ['role_id' => $manager->getKey(), 'rule_key' => $rule->value],
                    ['max_value_cents' => self::MANAGER_APPROVAL_LIMIT_CENTS],
                );
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
