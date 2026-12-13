<?php

namespace App\Support\Permissions;

use App\Enums\ApprovalRuleKey;

/**
 * Single source of truth for permissions, their module grouping, seeded roles and the default role matrix.
 */
class PermissionRegistry
{
    /**
     * Permissions grouped by module, in the order the role editor shows them.
     *
     * @return array<string, list<string>>
     */
    public function groups(): array
    {
        return [
            'Panels' => [
                'access_panel_admin',
                'access_panel_pos',
                'access_panel_warehouse',
                'access_panel_driver',
            ],
            'Users' => [
                'view_any_user',
                'view_user',
                'create_user',
                'update_user',
                'deactivate_user',
                'impersonate_user',
            ],
            'Roles' => [
                'view_any_role',
                'view_role',
                'create_role',
                'update_role',
                'delete_role',
            ],
            'Approvals' => [
                'view_any_approval_request',
                'view_approval_request',
                'create_approval_delegation',
                'manage_approval_delegations',
                'manage_approval_rules',
                ...$this->approvalPermissions(),
            ],
            'Audit & reporting' => [
                'view_any_activity_log',
                'export_activity_log',
                'view_access_report',
            ],
            'Administration' => [
                'manage_settings',
                'manage_reason_codes',
                'manage_document_sequences',
            ],
            'Field-level' => [
                'view_cost',
                'view_margin',
                'view_vendor_private',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function allPermissions(): array
    {
        return array_values(array_merge(...array_values($this->groups())));
    }

    /**
     * One approve permission per approval rule.
     *
     * @return list<string>
     */
    public function approvalPermissions(): array
    {
        return array_map(
            fn (ApprovalRuleKey $rule): string => $rule->permissionName(),
            ApprovalRuleKey::cases(),
        );
    }

    /**
     * Seeded roles keyed by role name (spec 4.5).
     *
     * @return array<string, array{label: string, description: string, requires_mfa: bool}>
     */
    public function roles(): array
    {
        return [
            'owner' => ['label' => 'Owner / Super Admin', 'description' => 'Full access to every panel, user, role and setting.', 'requires_mfa' => true],
            'manager' => ['label' => 'Purchasing & Sales Manager', 'description' => 'Runs purchasing and sales operations and approves operational exceptions.', 'requires_mfa' => true],
            'seller' => ['label' => 'Seller', 'description' => 'Back-office sales work on assigned customers and orders.', 'requires_mfa' => false],
            'cashier' => ['label' => 'Cashier', 'description' => 'Register checkout; uses a PIN at the register.', 'requires_mfa' => false],
            'inventory' => ['label' => 'Inventory / Warehouse', 'description' => 'Receiving, put-away, counts and transfers.', 'requires_mfa' => false],
            'accountant' => ['label' => 'Accountant', 'description' => 'Bookkeeping, approvals for register variance and cost visibility.', 'requires_mfa' => true],
            'driver' => ['label' => 'Driver', 'description' => 'Delivery runs and proof of delivery.', 'requires_mfa' => false],
            'cpa' => ['label' => 'Outside CPA', 'description' => 'Read-only accounting access and year-end adjusting entries.', 'requires_mfa' => true],
        ];
    }

    /**
     * Default permissions per seeded role (spec 9.2).
     *
     * @return array<string, list<string>>
     */
    public function matrix(): array
    {
        $ownerOnlyRules = [
            ApprovalRuleKey::BadDebtWriteOff,
            ApprovalRuleKey::PeriodReopen,
            ApprovalRuleKey::CreditTermsGrant,
            ApprovalRuleKey::RegisterVariance,
        ];

        $operationalApprovals = array_map(
            fn (ApprovalRuleKey $rule): string => $rule->permissionName(),
            array_filter(ApprovalRuleKey::cases(), fn (ApprovalRuleKey $rule): bool => ! in_array($rule, $ownerOnlyRules, true)),
        );

        $financialVisibility = ['view_cost', 'view_margin', 'view_vendor_private'];

        return [
            'owner' => $this->allPermissions(),
            'manager' => [
                'access_panel_admin',
                'access_panel_pos',
                'access_panel_warehouse',
                'view_any_approval_request',
                'view_approval_request',
                'create_approval_delegation',
                ...$operationalApprovals,
                ...$financialVisibility,
            ],
            'seller' => [
                'access_panel_admin',
            ],
            'cashier' => [
                'access_panel_pos',
            ],
            'inventory' => [
                'access_panel_admin',
                'access_panel_warehouse',
            ],
            'accountant' => [
                'access_panel_admin',
                'view_any_approval_request',
                'view_approval_request',
                'create_approval_delegation',
                ApprovalRuleKey::RegisterVariance->permissionName(),
                ...$financialVisibility,
            ],
            'driver' => [
                'access_panel_driver',
            ],
            'cpa' => [
                'access_panel_admin',
                'view_any_activity_log',
                ...$financialVisibility,
            ],
        ];
    }
}
