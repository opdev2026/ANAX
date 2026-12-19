<?php

namespace App\Policies;

use App\Models\PutawayTask;
use App\Models\User;

/**
 * Put-away task abilities: the queue is visible to put-away staff, and tasks are assigned or cancelled by a
 * supervisor. Completing a task at a bin is a warehouse-page action gated by perform_putaway.
 */
class PutawayTaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_putaway_task');
    }

    public function view(User $user): bool
    {
        return $user->can('view_any_putaway_task');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, PutawayTask $putawayTask): bool
    {
        return $user->can('assign_putaway_task') && $putawayTask->status->isOpen();
    }

    public function complete(User $user, PutawayTask $putawayTask): bool
    {
        return $user->can('perform_putaway') && $putawayTask->status->isOpen();
    }
}
