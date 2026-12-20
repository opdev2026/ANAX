<?php

namespace App\Support\Scheduling;

use App\Models\User;
use RuntimeException;

/**
 * The user a scheduled job acts as when it moves stock or changes a lot. InventoryService records a user on every
 * movement and checks permissions, so the job acts as the first active Owner. Without one nothing runs.
 */
final class SystemActor
{
    /**
     * @throws RuntimeException when no active Owner exists
     */
    public static function user(): User
    {
        $owner = User::query()
            ->active()
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'owner'))
            ->orderBy('id')
            ->first();

        if ($owner === null) {
            throw new RuntimeException('No active Owner account: scheduled stock jobs cannot act.');
        }

        return $owner;
    }
}
