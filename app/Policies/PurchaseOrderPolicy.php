<?php

namespace App\Policies;

use App\Enums\PurchaseOrderState;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Purchase order abilities. Each one is a permission plus the state rule the spec sets for it. Approval is decided
 * through the approvals engine (see PurchaseOrderService::approve) and is not a policy ability here.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_purchase_order');
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('view_purchase_order');
    }

    public function create(User $user): bool
    {
        return $user->can('create_purchase_order');
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('update_purchase_order') && $purchaseOrder->state->isEditable();
    }

    public function submit(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('submit_purchase_order') && $purchaseOrder->state === PurchaseOrderState::Draft;
    }

    public function send(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('send_purchase_order') && $purchaseOrder->state === PurchaseOrderState::Approved;
    }

    public function revise(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('revise_purchase_order')
            && in_array($purchaseOrder->state, [PurchaseOrderState::Approved, PurchaseOrderState::Sent], true);
    }

    public function cancel(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('cancel_purchase_order') && $purchaseOrder->state->canTransitionTo(PurchaseOrderState::Cancelled);
    }

    public function close(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('close_purchase_order') && $purchaseOrder->state === PurchaseOrderState::PartlyReceived;
    }

    public function export(User $user): bool
    {
        return $user->can('export_purchase_order');
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return false;
    }

    public function restore(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return false;
    }

    public function forceDelete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return false;
    }
}
