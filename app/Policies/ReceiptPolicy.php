<?php

namespace App\Policies;

use App\Enums\ReceiptState;
use App\Models\Receipt;
use App\Models\User;

/**
 * Receipt abilities. Confirm and void are also state rules: only a draft confirms, only a confirmed receipt voids.
 */
class ReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_receipt');
    }

    public function view(User $user): bool
    {
        return $user->can('view_receipt');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function confirm(User $user, Receipt $receipt): bool
    {
        return $user->can('confirm_receipt') && $receipt->state === ReceiptState::Draft;
    }

    public function void(User $user, Receipt $receipt): bool
    {
        return $user->can('void_receipt') && $receipt->state === ReceiptState::Confirmed;
    }
}
