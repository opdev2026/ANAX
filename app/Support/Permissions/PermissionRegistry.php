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
            'Catalog' => [
                'view_any_product',
                'view_product',
                'create_product',
                'update_product',
                'delete_product',
                'export_product',
                'activate_product',
                'view_any_category',
                'view_category',
                'create_category',
                'update_category',
                'delete_category',
                'view_any_brand',
                'view_brand',
                'create_brand',
                'update_brand',
                'delete_brand',
                'manage_tax_categories',
                'manage_units',
                'manage_barcodes',
                'view_any_price_list',
                'view_price_list',
                'create_price_list',
                'update_price_list',
                'export_price_list',
                'set_price',
                'bulk_update_price',
                'manage_markdown_rules',
            ],
            'Vendors' => [
                'view_any_vendor',
                'view_vendor',
                'create_vendor',
                'update_vendor',
                'hold_vendor',
                'export_vendor',
                'view_any_distribution_agreement',
                'view_distribution_agreement',
                'create_distribution_agreement',
                'update_distribution_agreement',
                'export_distribution_agreement',
                'view_any_vendor_product',
                'set_vendor_cost',
            ],
            'Purchasing' => [
                'view_any_purchase_order',
                'view_purchase_order',
                'create_purchase_order',
                'update_purchase_order',
                'submit_purchase_order',
                'send_purchase_order',
                'revise_purchase_order',
                'cancel_purchase_order',
                'close_purchase_order',
                'export_purchase_order',
                'view_reorder_suggestions',
                'convert_reorder_suggestions',
                'create_vendor_deposit',
                'view_any_vendor_deposit',
                'view_vendor_performance',
            ],
            'Receiving' => [
                'view_any_receipt',
                'view_receipt',
                'create_receipt',
                'confirm_receipt',
                'void_receipt',
                'view_any_putaway_task',
                'perform_putaway',
                'assign_putaway_task',
                'print_labels',
                'view_landed_cost',
            ],
            'Inventory control' => [
                'view_any_stock_count',
                'create_stock_count',
                'start_stock_count',
                'record_stock_count',
                'post_stock_count',
                'cancel_stock_count',
                'view_any_stock_adjustment',
                'create_stock_adjustment',
                'approve_stock_adjustment',
                'post_stock_adjustment',
                'view_any_transfer',
                'create_transfer',
                'ship_transfer',
                'receive_transfer',
                'cancel_transfer',
                'break_unit',
                'repack_unit',
                'manage_kits',
                'build_kit',
                'break_kit',
                'view_any_disposal',
                'create_disposal',
                'post_disposal',
                'view_any_replenishment_task',
                'perform_replenishment',
            ],
            'Customers' => [
                'view_any_customer',
                'view_customer',
                'create_customer',
                'update_customer',
                'export_customer',
                'merge_customer',
                'hold_customer',
                'scope_all_customers',
                'edit_customer_credit',
                'create_credit_request',
            ],
            'Warehouse & stock' => [
                'view_any_warehouse',
                'create_warehouse',
                'update_warehouse',
                'view_any_location',
                'create_location',
                'update_location',
                'generate_locations',
                'freeze_location',
                'view_any_lot',
                'view_lot',
                'hold_lot',
                'correct_lot_expiry',
                'view_stock_on_hand',
                'export_stock_on_hand',
                'view_stock_movements',
                'export_stock_movements',
                'reverse_stock_movement',
                'view_any_pallet',
                'move_pallet',
                'dissolve_pallet',
                'scope_all_warehouses',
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
                'manage_payment_terms',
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
     * @return array<string, array{label: string, description: string, alert_on_new_device: bool}>
     */
    public function roles(): array
    {
        return [
            'owner' => ['label' => 'Owner / Super Admin', 'description' => 'Full access to every panel, user, role and setting.', 'alert_on_new_device' => true],
            'manager' => ['label' => 'Purchasing & Sales Manager', 'description' => 'Runs purchasing and sales operations and approves operational exceptions.', 'alert_on_new_device' => true],
            'seller' => ['label' => 'Seller', 'description' => 'Back-office sales work on assigned customers and orders.', 'alert_on_new_device' => false],
            'cashier' => ['label' => 'Cashier', 'description' => 'Register checkout; uses a PIN at the register.', 'alert_on_new_device' => false],
            'inventory' => ['label' => 'Inventory / Warehouse', 'description' => 'Receiving, put-away, counts and transfers.', 'alert_on_new_device' => false],
            'accountant' => ['label' => 'Accountant', 'description' => 'Bookkeeping, approvals for register variance and cost visibility.', 'alert_on_new_device' => true],
            'driver' => ['label' => 'Driver', 'description' => 'Delivery runs and proof of delivery.', 'alert_on_new_device' => false],
            'cpa' => ['label' => 'Outside CPA', 'description' => 'Read-only accounting access and year-end adjusting entries.', 'alert_on_new_device' => true],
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
            ApprovalRuleKey::PriceBelowCost,
        ];

        $operationalApprovals = array_map(
            fn (ApprovalRuleKey $rule): string => $rule->permissionName(),
            array_filter(ApprovalRuleKey::cases(), fn (ApprovalRuleKey $rule): bool => ! in_array($rule, $ownerOnlyRules, true)),
        );

        $financialVisibility = ['view_cost', 'view_margin', 'view_vendor_private'];

        $catalogView = [
            'view_any_product',
            'view_product',
            'view_any_category',
            'view_category',
            'view_any_brand',
            'view_brand',
            'view_any_price_list',
            'view_price_list',
        ];

        $vendorView = ['view_any_vendor', 'view_vendor'];

        $agreementView = ['view_any_distribution_agreement', 'view_distribution_agreement'];

        $customerView = ['view_any_customer', 'view_customer'];

        $warehouseReadOnly = [
            'view_any_warehouse',
            'view_any_location',
            'view_any_lot',
            'view_lot',
            'view_stock_on_hand',
            'export_stock_on_hand',
            'view_stock_movements',
            'export_stock_movements',
            'scope_all_warehouses',
        ];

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
                ...$catalogView,
                ...$vendorView,
                'create_vendor',
                'update_vendor',
                'hold_vendor',
                'export_vendor',
                ...$agreementView,
                'create_distribution_agreement',
                'update_distribution_agreement',
                'export_distribution_agreement',
                'view_any_vendor_product',
                'set_vendor_cost',
                'view_any_purchase_order',
                'view_purchase_order',
                'create_purchase_order',
                'update_purchase_order',
                'submit_purchase_order',
                'send_purchase_order',
                'revise_purchase_order',
                'cancel_purchase_order',
                'close_purchase_order',
                'export_purchase_order',
                'view_reorder_suggestions',
                'convert_reorder_suggestions',
                'create_vendor_deposit',
                'view_any_vendor_deposit',
                'view_vendor_performance',
                'view_any_receipt',
                'view_receipt',
                'create_receipt',
                'confirm_receipt',
                'void_receipt',
                'view_any_putaway_task',
                'perform_putaway',
                'assign_putaway_task',
                'print_labels',
                'view_landed_cost',
                ...$customerView,
                'create_customer',
                'update_customer',
                'merge_customer',
                'hold_customer',
                'scope_all_customers',
                'create_credit_request',
                'create_product',
                'update_product',
                'export_product',
                'activate_product',
                'create_category',
                'update_category',
                'create_brand',
                'update_brand',
                'manage_barcodes',
                'create_price_list',
                'update_price_list',
                'export_price_list',
                'set_price',
                'bulk_update_price',
                'manage_markdown_rules',
                'view_any_warehouse',
                'create_warehouse',
                'update_warehouse',
                'view_any_location',
                'create_location',
                'update_location',
                'generate_locations',
                'freeze_location',
                'view_any_lot',
                'view_lot',
                'hold_lot',
                'correct_lot_expiry',
                'view_stock_on_hand',
                'export_stock_on_hand',
                'view_stock_movements',
                'export_stock_movements',
                'reverse_stock_movement',
                'view_any_pallet',
                'move_pallet',
                'dissolve_pallet',
                'scope_all_warehouses',
                'view_any_stock_count',
                'create_stock_count',
                'start_stock_count',
                'record_stock_count',
                'post_stock_count',
                'cancel_stock_count',
                'view_any_stock_adjustment',
                'create_stock_adjustment',
                'approve_stock_adjustment',
                'post_stock_adjustment',
                'view_any_transfer',
                'create_transfer',
                'ship_transfer',
                'receive_transfer',
                'cancel_transfer',
                'break_unit',
                'repack_unit',
                'manage_kits',
                'build_kit',
                'break_kit',
                'view_any_disposal',
                'create_disposal',
                'post_disposal',
                'view_any_replenishment_task',
                'perform_replenishment',
            ],
            'seller' => [
                'access_panel_admin',
                ...$catalogView,
                ...$customerView,
                'create_customer',
                'update_customer',
                'create_credit_request',
                'scope_all_warehouses',
            ],
            'cashier' => [
                'access_panel_pos',
                ...$catalogView,
            ],
            'inventory' => [
                'access_panel_admin',
                'access_panel_warehouse',
                ...$catalogView,
                'manage_barcodes',
                'export_product',
                ...$vendorView,
                'view_any_warehouse',
                'view_any_location',
                'view_any_lot',
                'view_lot',
                'view_stock_on_hand',
                'export_stock_on_hand',
                'view_stock_movements',
                'export_stock_movements',
                'view_any_pallet',
                'move_pallet',
                'dissolve_pallet',
                'view_any_purchase_order',
                'view_purchase_order',
                'view_reorder_suggestions',
                'view_any_receipt',
                'view_receipt',
                'create_receipt',
                'confirm_receipt',
                'view_any_putaway_task',
                'perform_putaway',
                'print_labels',
                'view_any_stock_count',
                'record_stock_count',
                'view_any_stock_adjustment',
                'create_stock_adjustment',
                'view_any_transfer',
                'create_transfer',
                'ship_transfer',
                'receive_transfer',
                'break_unit',
                'repack_unit',
                'build_kit',
                'break_kit',
                'view_any_disposal',
                'create_disposal',
                'view_any_replenishment_task',
                'perform_replenishment',
            ],
            'accountant' => [
                'access_panel_admin',
                'view_any_approval_request',
                'view_approval_request',
                'create_approval_delegation',
                ApprovalRuleKey::RegisterVariance->permissionName(),
                ...$financialVisibility,
                ...$catalogView,
                'manage_tax_categories',
                'export_product',
                ...$vendorView,
                ...$agreementView,
                'view_any_vendor_product',
                ...$customerView,
                'scope_all_customers',
                'hold_customer',
                'create_credit_request',
                'manage_payment_terms',
                'view_any_purchase_order',
                'view_purchase_order',
                'create_vendor_deposit',
                'view_any_vendor_deposit',
                'view_vendor_performance',
                'view_any_receipt',
                'view_receipt',
                'view_landed_cost',
                ...$warehouseReadOnly,
            ],
            'driver' => [
                'access_panel_driver',
            ],
            'cpa' => [
                'access_panel_admin',
                'view_any_activity_log',
                ...$financialVisibility,
                ...$catalogView,
                'export_product',
                ...$vendorView,
                ...$agreementView,
                'view_any_vendor_product',
                ...$customerView,
                'scope_all_customers',
                ...$warehouseReadOnly,
                'view_any_purchase_order',
                'view_purchase_order',
                'view_any_vendor_deposit',
                'view_any_receipt',
                'view_receipt',
                'view_landed_cost',
            ],
        ];
    }
}
